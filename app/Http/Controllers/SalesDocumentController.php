<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\ConvertSalesDocument;
use App\Actions\Inventory\InvoiceTotals;
use App\DataTable;
use App\Http\Requests\SaveInvoiceRequest;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\PurchaseDocument;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SalesDocumentController extends Controller
{
    public function index(Request $request, string $module): View|RedirectResponse
    {
        abort_unless($request->user()->canAccessModule($module), 403);
        $canView = $request->user()->hasModulePermission($module, 'view');
        if (! $canView && ! $request->user()->hasModulePermission($module, 'edit') && ! $request->user()->hasModulePermission($module, 'delete')) {
            return redirect()->route('sales-documents.create', compact('module'));
        }
        $filters = DataTable::filters($request, ['number', 'document_date', 'total_paise', 'status'], 'document_date', 'desc');
        $data = $request->validate(['status' => ['nullable', 'in:draft,converted,cancelled'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $query = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)
            ->when($filters['search'], fn ($query, $search) => $query->where(fn ($query) => $query->where('number', 'like', '%'.$search.'%')->orWhereHas('party', fn ($party) => $party->where('name', 'like', '%'.$search.'%'))))
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('document_date', '>=', $date))
            ->when($data['to'] ?? null, fn ($query, $date) => $query->whereDate('document_date', '<=', $date));

        return view('invoices.sales-documents', [
            'canView' => $canView, 'title' => $this->label($module), 'module' => $module, 'filters' => $filters,
            'draftCount' => (clone $query)->where('status', 'draft')->count(),
            'convertedCount' => (clone $query)->where('status', 'converted')->count(),
            'documents' => $query->with(['party', 'creator', 'invoice'])->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString(),
        ]);
    }

    public function create(Request $request, string $module): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'create'), 403);

        return app(InvoiceController::class)->createView($request, $module)->with(['title' => 'Create '.$this->label($module), 'draft' => true, 'salesDocument' => true]);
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
        $paths = [];
        try {
            $document = DB::transaction(function () use ($request, $module, $id, $data, &$paths): PurchaseDocument {
                if (! $id) {
                    User::query()->whereKey($request->user()->id)->lockForUpdate()->sole();
                }
                $doc = $id ? PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->lockForUpdate()->findOrFail($id) : PurchaseDocument::query()->where('submission_token', $data['submission_token'])->first();
                if ($doc && ! $id) {
                    abort_unless($doc->created_by === $request->user()->id && $doc->module === $module, 403);

                    return $doc;
                }
                if ($doc && ($doc->status !== 'draft' || $doc->revision !== (int) ($data['revision'] ?? 0))) {
                    throw ValidationException::withMessages(['revision' => 'This document changed or was converted. Reload it before editing.']);
                }
                if (! $doc && Invoice::query()->where('submission_token', $data['submission_token'])->exists()) {
                    throw ValidationException::withMessages(['submission_token' => 'This token already belongs to an invoice. Reload the form.']);
                }
                $owner = $doc ? $doc->creator : $request->user();
                $party = BusinessRecord::query()->visibleTo($owner)->where('module', 'parties')->whereKey($data['party_id'])->lockForUpdate()->firstOrFail();
                if ($party->partyProfile?->user_id === $owner->id) {
                    throw ValidationException::withMessages(['party_id' => 'Choose another party for this document.']);
                }
                $ids = array_unique(array_column($data['lines'], 'item_id'));
                $items = BusinessRecord::query()->inventoryItemsFor($owner)->whereIn('id', $ids)->with('itemProfile')->get()->keyBy('id');
                if ($items->count() !== count($ids)) {
                    throw ValidationException::withMessages(['lines' => 'Choose accessible catalog items.']);
                }
                foreach (['cost_center_id' => 'cost-centers', 'sub_cost_center_id' => 'sub-cost-centers'] as $key => $area) {
                    if (! empty($data[$key])) {
                        abort_unless(BusinessRecord::query()->visibleTo($owner)->where('module', $area)->whereKey($data[$key])->exists(), 403);
                    }
                }
                foreach ($data['lines'] as &$line) {
                    if ($line['discount_mode'] === 'percent' && $line['discount_value'] > 100) {
                        throw ValidationException::withMessages(['lines' => 'Percentage discount cannot exceed 100.']);
                    }
                    $line['item_name'] = $items[$line['item_id']]->name;
                    $line['code'] = $items[$line['item_id']]->itemProfile?->code;
                    unset($line['id'], $line['serials'], $line['stock_unit_ids']);
                }
                unset($line);
                $totals = app(InvoiceTotals::class)->calculate($data['lines'], InvoiceTotals::paise($data['overall_discount'] ?? 0));
                $files = $doc?->data['files'] ?? [];
                $uploads = $request->file('attachments', []);
                if (count($files) + count($uploads) > 10) {
                    throw ValidationException::withMessages(['attachments' => 'A document can contain at most 10 attachments.']);
                }
                foreach ($uploads as $file) {
                    $hash = hash_file('sha256', $file->getRealPath());
                    if (in_array($hash, array_column($files, 'sha256'), true)) {
                        continue;
                    }
                    $path = $file->store('invoice-attachments', 'local');
                    if ($path === false) {
                        throw ValidationException::withMessages(['attachments' => 'Attachment could not be stored. Please retry.']);
                    }
                    $paths[] = $path;
                    $files[] = ['path' => $path, 'name' => $file->getClientOriginalName(), 'sha256' => $hash];
                }
                $data['files'] = $files;
                $data['payment_type'] = 'credit';
                $attributes = ['party_id' => $party->id, 'user_group_id' => $party->user_group_id, 'document_date' => $data['invoice_date'], 'data' => Arr::except($data, ['attachments', 'submission_token', 'revision', 'lines_payload', 'bank_account_id']), 'total_paise' => $totals['total_paise']];
                $before = $doc?->toArray();
                if ($doc) {
                    $doc->update($attributes + ['revision' => $doc->revision + 1]);
                } else {
                    $doc = PurchaseDocument::query()->create($attributes + ['module' => $module, 'number' => ($module === 'estimate-quotation' ? 'EQ-' : 'DC-').strtoupper(Str::random(12)), 'submission_token' => $data['submission_token'], 'created_by' => $owner->id, 'company_snapshot' => $owner->company_profile]);
                }
                Activity::record($request->user(), 'Saved sales document', $doc, $before, $doc->toArray());

                return $doc;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($paths);
            throw $exception;
        }

        $route = $request->user()->hasModulePermission($module, 'view') ? 'sales-documents.show' : ($id ? 'sales-documents.edit' : 'sales-documents.create');

        return redirect()->route($route, ['module' => $module, 'document' => $route === 'sales-documents.create' ? null : $document->id])->with('success', 'Document saved. Stock and receivable will be posted when converted to sales.');
    }

    public function show(Request $request, string $module, int $document): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'view'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->with(['party.partyProfile', 'creator', 'invoice'])->findOrFail($document);

        return view('invoices.sales-document-show', ['title' => $doc->number, 'module' => $module, 'label' => $this->label($module), 'document' => $doc]);
    }

    public function edit(Request $request, string $module, int $document): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'edit'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->where('status', 'draft')->findOrFail($document);

        return app(InvoiceController::class)->createView($request, $module, seller: $doc->creator)->with(['title' => 'Edit '.$doc->number, 'salesDocument' => true, 'draft' => true, 'document' => $doc, 'token' => $doc->submission_token, 'initialLines' => $doc->data['lines'], 'initialData' => $doc->data]);
    }

    public function conversion(Request $request, string $module, int $document): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'edit') && $request->user()->hasModulePermission('sales-invoice', 'create'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->where('status', 'draft')->findOrFail($document);
        $data = array_replace($doc->data, ['invoice_date' => today()->toDateString(), 'due_date' => null]);

        return app(InvoiceController::class)->createView($request, $module, seller: $doc->creator)->with(['title' => 'Convert '.$doc->number.' to sales', 'salesDocument' => true, 'conversion' => $doc, 'token' => $doc->submission_token, 'initialLines' => $doc->data['lines'], 'initialData' => $data, 'serialEndpoint' => route('sales-documents.serials', ['module' => $module, 'document' => $doc->id, 'record' => '__ITEM__'])]);
    }

    public function serials(Request $request, string $module, int $document, int $record): JsonResponse
    {
        abort_unless($request->user()->hasModulePermission($module, 'edit') && $request->user()->hasModulePermission('sales-invoice', 'create'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->where('status', 'draft')->findOrFail($document);

        $matches = false;
        foreach ($doc->data['lines'] as $line) {
            if ((int) $line['item_id'] === $record) {
                $matches = true;
                break;
            }
        }
        abort_unless($matches, 404);

        return app(StockOutController::class)->availableSerials($request, $doc->creator, $record);
    }

    public function convert(SaveInvoiceRequest $request, string $module, int $document): RedirectResponse
    {
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->findOrFail($document);
        $invoice = app(ConvertSalesDocument::class)->execute($request->user(), $doc, $request->validated());

        $target = $request->user()->hasModulePermission('sales-invoice', 'view')
            ? route('invoices.show', ['module' => 'sales-invoice', 'record' => $invoice->id])
            : ($request->user()->hasModulePermission($module, 'view') ? route('sales-documents.show', ['module' => $module, 'document' => $doc->id]) : route('dashboard'));

        return redirect($target)->with('success', 'Converted to sales. Exact serials, party stock and receivable have been posted once.');
    }

    public function destroy(Request $request, string $module, int $document): RedirectResponse
    {
        abort_unless($request->user()->hasModulePermission($module, 'delete'), 403);
        DB::transaction(function () use ($request, $module, $document): void {
            $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->lockForUpdate()->findOrFail($document);
            if ($doc->status !== 'draft') {
                throw ValidationException::withMessages(['document' => 'Only unconverted documents can be cancelled.']);
            }
            $doc->update(['status' => 'cancelled', 'revision' => $doc->revision + 1]);
            Activity::record($request->user(), 'Cancelled sales document', $doc);
        });

        return redirect()->route('sales-documents.index', compact('module'))->with('success', 'Document cancelled and retained in the audit history.');
    }

    public function attachment(Request $request, string $module, int $document, int $position): StreamedResponse
    {
        abort_unless($request->user()->hasModulePermission($module, 'view'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', $module)->findOrFail($document);
        $file = ($doc->data['files'] ?? [])[$position] ?? null;
        abort_unless($file, 404);

        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    private function label(string $module): string
    {
        return $module === 'estimate-quotation' ? 'Estimate / quotation' : 'Delivery challan';
    }
}
