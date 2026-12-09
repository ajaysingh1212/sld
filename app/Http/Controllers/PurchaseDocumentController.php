<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\InvoiceTotals;
use App\Actions\Inventory\PostInvoice;
use App\Http\Requests\SaveInvoiceRequest;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\PurchaseDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PurchaseDocumentController extends Controller
{
    public function index(Request $request, string $module): View|RedirectResponse
    {
        abort_unless($request->user()->canAccessModule($module), 403);
        if (! $request->user()->hasModulePermission($module, 'view')) {
            return redirect()->route('purchase-documents.create', ['module' => $module]);
        }
        if ($module === 'smart-purchase' && ! $request->boolean('register')) {
            return $this->suggestions($request);
        }
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:draft,converted,cancelled'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $query = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->with(['party', 'invoice']);
        $query->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$s.'%')->orWhereHas('party', fn ($p) => $p->where('name', 'like', '%'.$s.'%'))))->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('document_date', '>=', $d))->when($data['to'] ?? null, fn ($q, $d) => $q->whereDate('document_date', '<=', $d));

        return view('invoices.documents', ['title' => $module === 'smart-purchase' ? 'Smart purchase' : 'Purchase estimates', 'module' => $module, 'documents' => $query->latest('id')->paginate(20)->withQueryString()]);
    }

    public function create(Request $request, string $module): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'create'), 403);
        if ($module === 'smart-purchase' && ! $request->boolean('next')) {
            return $this->suggestions($request);
        }
        $view = app(InvoiceController::class)->create($request, $module);
        $lines = $module === 'smart-purchase' ? $this->salesLines($request) : [];

        return $view->with(['title' => $module === 'smart-purchase' ? 'Review smart purchase' : 'Create purchase estimate', 'draft' => true, 'initialLines' => $lines]);
    }

    private function suggestions(Request $request): View
    {
        [$from,$to] = $this->period($request);

        return view('invoices.suggestions', ['title' => 'Smart purchase planner', 'module' => 'smart-purchase', 'from' => $from, 'to' => $to, 'lines' => $this->salesLines($request)]);
    }

    /** @return array{string,string} */
    private function period(Request $request): array
    {
        $data = $request->validate(['period' => ['nullable', 'in:today,yesterday,week,month,last-month,year,custom'], 'from' => ['required_if:period,custom', 'nullable', 'date'], 'to' => ['required_if:period,custom', 'nullable', 'date', 'after_or_equal:from']]);
        $today = today();

        return match ($data['period'] ?? 'week') {
            'today' => [$today->toDateString(), $today->toDateString()], 'yesterday' => [$today->copy()->subDay()->toDateString(), $today->copy()->subDay()->toDateString()],
            'month' => [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()], 'last-month' => [$today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'year' => [$today->copy()->startOfYear()->toDateString(), $today->toDateString()], 'custom' => [$data['from'], $data['to']], default => [$today->copy()->startOfWeek()->toDateString(), $today->toDateString()]
        };
    }

    /** @return array<int,array<string,mixed>> */
    private function salesLines(Request $request): array
    {
        [$from,$to] = $this->period($request);
        $sales = BusinessRecord::query()->visibleTo($request->user())->where('business_records.module', 'sales-invoice')->where('business_records.status', '!=', 'void')->whereDate('business_records.record_date', '>=', $from)->whereDate('business_records.record_date', '<=', $to)->leftJoin('invoice_lines', 'invoice_lines.business_record_id', '=', 'business_records.id')->leftJoin('stock_movements as sale_movements', fn ($join) => $join->on('sale_movements.business_record_id', '=', 'business_records.id')->where('sale_movements.direction', -1))->leftJoin('stock_units as sale_units', 'sale_units.id', '=', 'sale_movements.stock_unit_id')->selectRaw("business_records.item_id, COALESCE(invoice_lines.item_type, sale_units.item_type, 'fuel') as sold_type, SUM(CASE WHEN sale_movements.id IS NOT NULL THEN 1 ELSE business_records.quantity END) as sold_quantity")->groupBy('business_records.item_id')->groupByRaw("COALESCE(invoice_lines.item_type, sale_units.item_type, 'fuel')")->get();
        $items = BusinessRecord::query()->inventoryItemsFor($request->user())->with('itemProfile')->whereIn('id', $sales->pluck('item_id'))->get()->keyBy('id');

        return $sales->filter(fn ($sale) => isset($items[$sale->item_id]) && $sale->getAttribute('sold_quantity') > 0)->map(function ($sale) use ($items): array {
            $item = $items[$sale->item_id];

            return ['item_id' => $item->id, 'item_name' => $item->name, 'item_type' => $sale->getAttribute('sold_type'), 'quantity' => (int) $sale->getAttribute('sold_quantity'), 'gst_price' => $item->itemProfile?->purchase_gst_paise / 100, 'cash_price' => $item->itemProfile?->purchase_cash_paise / 100, 'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0, 'serials' => []];
        })->values()->all();
    }

    public function store(SaveInvoiceRequest $request, string $module): RedirectResponse
    {
        return $this->save($request, $module);
    }

    public function update(SaveInvoiceRequest $request, string $module, int $document): RedirectResponse
    {
        return $this->save($request, $module, $document);
    }

    private function save(SaveInvoiceRequest $request, string $module, ?int $id = null): RedirectResponse
    {
        $data = $request->validated();
        $document = DB::transaction(function () use ($request, $module, $id, $data): PurchaseDocument {
            $party = BusinessRecord::query()->visibleTo($request->user())->where('module', 'parties')->whereKey($data['party_id'])->lockForUpdate()->firstOrFail();
            $document = $id ? PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->lockForUpdate()->findOrFail($id) : PurchaseDocument::query()->where('submission_token', $data['submission_token'])->first();
            if ($document && ! $id) {
                abort_unless($document->created_by === $request->user()->id && $document->module === $module, 403);

                return $document;
            }
            if ($document && ($document->status !== 'draft' || $document->revision !== (int) ($data['revision'] ?? 0))) {
                throw ValidationException::withMessages(['revision' => 'This draft changed or was converted. Reload it before editing.']);
            }
            $ids = array_unique(array_column($data['lines'], 'item_id'));
            $items = BusinessRecord::query()->inventoryItemsFor($request->user())->whereIn('id', $ids)->get()->keyBy('id');
            if (count($ids) !== $items->count()) {
                throw ValidationException::withMessages(['lines' => 'Choose accessible items.']);
            }
            foreach ($data['lines'] as &$line) {
                if ($line['discount_mode'] === 'percent' && $line['discount_value'] > 100) {
                    throw ValidationException::withMessages(['lines' => 'Discount cannot exceed 100%.']);
                }
                $line['item_name'] = $items[$line['item_id']]->name;
                unset($line['serials'],$line['stock_unit_ids'],$line['id']);
            }
            unset($line);
            $totals = app(InvoiceTotals::class)->calculate($data['lines'], InvoiceTotals::paise($data['overall_discount'] ?? 0));
            $data['payment_type'] = 'credit';
            $files = $document?->data['files'] ?? [];
            $uploads = $request->allFiles()['attachments'] ?? [];
            if (! is_array($uploads) || count($files) + count($uploads) > 10) {
                throw ValidationException::withMessages(['attachments' => 'At most 10 attachment files are allowed.']);
            }
            foreach ($uploads as $upload) {
                $path = $upload->store('invoice-attachments', 'local');
                if ($path === false) {
                    throw ValidationException::withMessages(['attachments' => 'The attachment could not be stored. Please retry.']);
                }
                $files[] = ['path' => $path, 'name' => $upload->getClientOriginalName()];
            }
            $data['files'] = $files;
            $attributes = ['party_id' => $party->id, 'user_group_id' => $party->user_group_id, 'document_date' => $data['invoice_date'], 'data' => Arr::except($data, ['attachments', 'submission_token', 'revision', 'lines_payload']), 'total_paise' => $totals['total_paise']];
            if ($document) {
                $document->update($attributes + ['revision' => $document->revision + 1]);
            } else {
                $document = PurchaseDocument::query()->create($attributes + ['module' => $module, 'number' => ($module === 'smart-purchase' ? 'SP-' : 'PE-').strtoupper(Str::random(12)), 'submission_token' => $data['submission_token'], 'created_by' => $request->user()->id, 'company_snapshot' => $request->user()->company_profile]);
            }
            Activity::record($request->user(), 'Saved purchase draft', $document, null, ['revision' => $document->revision, 'total_paise' => $document->total_paise]);

            return $document;
        }, 3);

        return redirect()->route('purchase-documents.show', ['module' => $module, 'document' => $document->id])->with('success', 'Draft saved. No stock or payable has been posted.');
    }

    public function attachment(Request $request, string $module, int $document, int $position): StreamedResponse
    {
        abort_unless($request->user()->hasModulePermission($module, 'view'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->findOrFail($document);
        $file = ($doc->data['files'] ?? [])[$position] ?? null;
        abort_unless($file !== null, 404);

        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    public function show(Request $request, string $module, int $document): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'view'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->with(['party', 'creator', 'invoice'])->findOrFail($document);

        return view('invoices.document-show', ['title' => $doc->number, 'module' => $module, 'document' => $doc]);
    }

    public function edit(Request $request, string $module, int $document): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'edit'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->where('status', 'draft')->findOrFail($document);

        return app(InvoiceController::class)->createView($request, $module)->with(['title' => 'Edit '.$doc->number, 'draft' => true, 'document' => $doc, 'initialLines' => $doc->data['lines'], 'initialData' => $doc->data]);
    }

    public function conversion(Request $request, string $module, int $document): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'edit') && $request->user()->hasModulePermission('purchase', 'create'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->where('status', 'draft')->findOrFail($document);

        return app(InvoiceController::class)->createView($request, 'purchase')->with(['title' => 'Convert '.$doc->number.' to purchase', 'conversion' => $doc, 'initialLines' => $doc->data['lines'], 'initialData' => array_replace($doc->data, ['invoice_date' => today()->toDateString()])]);
    }

    public function convert(SaveInvoiceRequest $request, string $module, int $document): RedirectResponse
    {
        abort_unless($request->user()->hasModulePermission($module, 'edit') && $request->user()->hasModulePermission('purchase', 'create'), 403);
        $invoice = DB::transaction(function () use ($request, $module, $document): Invoice {
            $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->lockForUpdate()->findOrFail($document);
            if ($doc->status === 'converted') {
                return $doc->invoice;
            }
            if ($doc->status !== 'draft' || $doc->revision !== (int) $request->input('revision')) {
                throw ValidationException::withMessages(['revision' => 'Draft changed. Reload conversion.']);
            }
            $data = $request->validated();
            $expected = $this->lineIdentity($doc->data['lines']);
            $actual = $this->lineIdentity($data['lines']);
            if ($expected !== $actual || (int) $data['party_id'] !== $doc->party_id) {
                throw ValidationException::withMessages(['lines' => 'Conversion must retain the saved items, types, quantities and party. Edit the draft first to change them.']);
            }
            $data['submission_token'] = $doc->submission_token;
            $data['payment_type'] = 'credit';
            $invoice = app(PostInvoice::class)->execute($request->user(), 'purchase', $data);
            $invoice->update(['source_document_id' => $doc->id, 'company_snapshot' => $doc->company_snapshot, 'attachments' => $doc->data['files'] ?? []]);
            $doc->update(['status' => 'converted', 'invoice_id' => $invoice->id, 'revision' => $doc->revision + 1]);
            app(InvoiceController::class)->storeAttachments($request, $invoice);
            Activity::record($request->user(), 'Converted purchase draft', $doc, null, ['invoice_id' => $invoice->id]);

            return $invoice;
        }, 3);

        return redirect()->route('invoices.show', ['module' => 'purchase', 'record' => $invoice->id])->with('success', 'Converted once. All serials, stock and payable posted.');
    }

    /** @param array<int,array<string,mixed>> $lines
     * @return list<array{int,string,int}>
     */
    private function lineIdentity(array $lines): array
    {
        $identities = [];
        foreach ($lines as $line) {
            $identities[] = [(int) $line['item_id'], $line['item_type'], (int) $line['quantity']];
        } sort($identities);

        return $identities;
    }

    public function destroy(Request $request, string $module, int $document): RedirectResponse
    {
        abort_unless($request->user()->hasModulePermission($module, 'delete'), 403);
        DB::transaction(function () use ($request, $module, $document): void {
            $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->lockForUpdate()->findOrFail($document);
            if ($doc->status !== 'draft') {
                throw ValidationException::withMessages(['document' => 'Only unconverted drafts can be cancelled.']);
            }
            $doc->update(['status' => 'cancelled', 'revision' => $doc->revision + 1]);
            Activity::record($request->user(), 'Cancelled purchase draft', $doc);
        });

        return redirect()->route('purchase-documents.index', ['module' => $module, 'register' => 1])->with('success', 'Draft cancelled; retained for audit.');
    }
}
