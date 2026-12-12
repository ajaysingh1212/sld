<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\PostInvoice;
use App\Actions\Inventory\SaleStock;
use App\Actions\Inventory\UpdatePurchase;
use App\Actions\Inventory\UpdateSale;
use App\DataTable;
use App\Enums\ItemType;
use App\Http\Requests\SaveInvoiceRequest;
use App\Models\BankAccount;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function index(Request $request, string $module): View|RedirectResponse
    {
        abort_unless($request->user()->canAccessModule($module), 403);
        if (! $request->user()->hasModulePermission($module, 'view')) {
            return redirect()->route('invoices.create', ['module' => $module]);
        }
        $filters = DataTable::filters($request, ['number', 'invoice_date', 'total_paise', 'paid_paise'], 'invoice_date', 'desc');
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'party_id' => ['nullable', 'integer'], 'payment_status' => ['nullable', 'in:unpaid,partial,paid']]);
        $query = Invoice::query()->visibleTo($request->user())->where('kind', $module === 'sales-invoice' ? 'sale' : 'purchase');
        $query->when($filters['search'], fn ($query, $term) => $query->where(fn ($query) => $query->where('number', 'like', '%'.$term.'%')->orWhere('supplier_bill_number', 'like', '%'.$term.'%')->orWhereHas('party', fn ($party) => $party->where('name', 'like', '%'.$term.'%'))));
        $query->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('invoice_date', '>=', $date))->when($data['to'] ?? null, fn ($query, $date) => $query->whereDate('invoice_date', '<=', $date))->when($data['party_id'] ?? null, fn ($query, $id) => $query->where('party_id', $id));
        if (($data['payment_status'] ?? '') === 'paid') {
            $query->whereRaw('paid_paise + returned_paise >= total_paise');
        }
        if (($data['payment_status'] ?? '') === 'unpaid') {
            $query->where('paid_paise', 0)->whereRaw('total_paise > returned_paise');
        }
        if (($data['payment_status'] ?? '') === 'partial') {
            $query->where('paid_paise', '>', 0)->whereRaw('paid_paise + returned_paise < total_paise');
        }

        return view('invoices.index', ['title' => $module === 'sales-invoice' ? 'Sales invoices' : 'Purchases', 'module' => $module, 'filters' => $filters,
            'total' => (clone $query)->sum('total_paise'), 'due' => (clone $query)->sum('total_paise') - (clone $query)->sum('paid_paise') - (clone $query)->sum('returned_paise'),
            'invoices' => $query->with(['party', 'creator', 'sourceDocument'])->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString(), 'parties' => $this->parties($request)]);
    }

    public function create(Request $request, string $module): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'create'), 403);

        return $this->createView($request, $module);
    }

    public function createView(Request $request, string $module, ?Invoice $invoice = null, ?User $seller = null): View
    {
        $seller ??= $invoice ? $invoice->creator : $request->user();
        $allocated = $invoice ? app(SaleStock::class)->allocations($invoice)->pluck('stock_unit_id')->all() : [];
        $stock = StockUnit::query()->where(fn ($query) => $query->where(fn ($query) => $query->heldBy($seller)->available())->orWhereIn('id', $allocated))->get(['item_id', 'item_type']);
        $items = BusinessRecord::query()->where('module', 'items')->where(fn ($query) => $query->inventoryItemsFor($seller)->when($invoice, fn ($query) => $query->orWhereIn('id', $invoice->lines->pluck('item_id'))))
            ->when($module === 'sales-invoice', fn ($query) => $query->whereIn('id', $stock->pluck('item_id')->merge($invoice?->lines->pluck('item_id') ?? [])))
            ->with('itemProfile')->orderBy('name')->get();
        $stockCounts = $stock->groupBy('item_id')->map(fn ($units) => $units->countBy(fn ($unit) => $unit->item_type->value)->all())->all();

        return view('invoices.form', ['title' => $module === 'sales-invoice' ? 'Create sales invoice' : 'Create purchase', 'module' => $module, 'types' => ItemType::options(),
            'parties' => BusinessRecord::query()->visibleTo($seller)->where('module', 'parties')->orderBy('name')->get(), 'items' => $items, 'stockCounts' => $stockCounts,
            'banks' => BankAccount::query()->visibleTo($request->user())->with('record')->get(),
            'costCenters' => BusinessRecord::query()->visibleTo($request->user())->where('module', 'cost-centers')->orderBy('name')->get(),
            'subCostCenters' => BusinessRecord::query()->visibleTo($request->user())->where('module', 'sub-cost-centers')->orderBy('name')->get(), 'token' => old('submission_token', (string) Str::uuid())]);
    }

    public function store(Request $request, string $module): RedirectResponse
    {
        if (! $request->has('lines') && ! $request->has('lines_payload') && $request->has('item_id') && $request->has('record_date')) {
            return app(WorkspaceController::class)->store($request, $module);
        }
        $data = app(SaveInvoiceRequest::class)->validated();
        $invoice = DB::transaction(function () use ($request, $module, $data): Invoice {
            $invoice = app(PostInvoice::class)->execute($request->user(), $module, $data);
            $this->storeAttachments($request, $invoice);

            return $invoice;
        }, 3);

        return redirect()->route('invoices.show', ['module' => $module, 'record' => $invoice->id])->with('success', 'Invoice posted. Stock, party balance and audit history are updated.');
    }

    public function show(Request $request, string $module, int $record): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'view'), 403);
        $invoice = Invoice::query()->visibleTo($request->user())->where('kind', $module === 'sales-invoice' ? 'sale' : 'purchase')->findOrFail($record)->load(['party', 'creator', 'lines.record.stockMovements.unit', 'payments.bank.record', 'payments.creator', 'sourceDocument', 'returns.creator', 'salesReturns.creator', 'salesReturns.creditNote', 'replacements' => fn ($query) => $query->visibleTo($request->user())->with('creator')]);

        return view('invoices.show', ['title' => $invoice->number, 'module' => $module, 'invoice' => $invoice]);
    }

    public function edit(Request $request, string $module, int $record): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'edit'), 403);
        $invoice = Invoice::query()->visibleTo($request->user())->where('kind', $module === 'sales-invoice' ? 'sale' : 'purchase')->with('lines')->findOrFail($record);
        if ($invoice->kind === 'sale') {
            DB::transaction(function () use ($invoice): void {
                $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
                app(SaleStock::class)->ensure($locked);
            });
        }
        $allocations = app(SaleStock::class)->allocations($invoice);
        $allocatedUnits = StockUnit::query()->whereIn('id', $allocations->pluck('stock_unit_id'))->withMax('movements', 'id')->get()->keyBy('id');
        $locked = $allocations->filter(fn ($allocation) => ! app(SaleStock::class)->canReverse($allocation, $allocatedUnits[$allocation->stock_unit_id]));
        $lines = $invoice->lines->map(fn ($line) => ['id' => $line->id, 'item_id' => $line->item_id, 'item_type' => $line->item_type, 'quantity' => $line->quantity, 'description' => $line->description, 'unit' => $line->unit, 'gst_price' => $line->gst_unit_paise / 100, 'cash_price' => $line->cash_unit_paise / 100, 'tax_rate' => $line->tax_basis_points / 100, 'discount_mode' => $line->discount_mode, 'discount_value' => $line->discount_value,
            'stock_unit_ids' => $allocations->where('invoice_line_id', $line->id)->pluck('stock_unit_id')->all(),
            'locked_ids' => $locked->where('invoice_line_id', $line->id)->pluck('stock_unit_id')->all(),
            'serials' => $invoice->kind === 'purchase' ? StockUnit::query()->where('source_record_id', $line->business_record_id)->where('status', '!=', 'void')->orderBy('id')->get()->map(fn ($unit) => ['serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number])->all() : []])->all();

        return $this->createView($request, $module, $invoice)->with(['title' => 'Edit '.$invoice->number, 'invoice' => $invoice, 'initialLines' => $lines, 'initialData' => array_replace($invoice->toArray(), ['due_date' => $invoice->due_date?->toDateString()]) + ['overall_discount' => $invoice->overall_discount_paise / 100]]);
    }

    public function update(SaveInvoiceRequest $request, string $module, int $record): RedirectResponse
    {

        $invoice = Invoice::query()->visibleTo($request->user())->where('kind', $module === 'sales-invoice' ? 'sale' : 'purchase')->findOrFail($record);
        $invoice = DB::transaction(function () use ($request, $invoice): Invoice {
            $updated = app($invoice->kind === 'sale' ? UpdateSale::class : UpdatePurchase::class)->execute($request->user(), $invoice, $request->validated());
            $this->storeAttachments($request, $updated);

            return $updated;
        }, 3);

        return redirect()->route('invoices.show', ['module' => $module, 'record' => $invoice->id])->with('success', 'Invoice revised. Only added or removed serials changed stock.');
    }

    public function storeAttachments(Request $request, Invoice $invoice): void
    {
        if (! $request->hasFile('attachments')) {
            return;
        }
        DB::transaction(function () use ($request, $invoice): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $files = $locked->attachments ?? [];
            $uploads = $request->allFiles()['attachments'] ?? [];
            if (! is_array($uploads)) {
                throw ValidationException::withMessages(['attachments' => 'Choose an array of attachment files.']);
            }
            $uploads = array_filter($uploads, fn ($upload) => ! in_array(hash_file('sha256', $upload->getRealPath()), array_column($files, 'sha256'), true));
            if (count($files) + count($uploads) > 10) {
                throw ValidationException::withMessages(['attachments' => 'An invoice can contain at most 10 attachments.']);
            }
            foreach ($uploads as $file) {
                $path = $file->store('invoice-attachments', 'local');
                if ($path === false) {
                    throw ValidationException::withMessages(['attachments' => 'Attachment could not be stored. Please retry.']);
                }
                $files[] = ['path' => $path, 'name' => $file->getClientOriginalName(), 'sha256' => hash_file('sha256', $file->getRealPath())];
            }
            $locked->update(['attachments' => $files]);
        });
    }

    public function attachment(Request $request, int $record, int $position): StreamedResponse
    {
        $invoice = Invoice::query()->visibleTo($request->user())->findOrFail($record);
        abort_unless($request->user()->hasModulePermission($invoice->kind === 'sale' ? 'sales-invoice' : 'purchase', 'view'), 403);
        $file = ($invoice->attachments ?? [])[$position] ?? null;
        abort_unless($file !== null, 404);

        return Storage::disk('local')->download($file['path'], $file['name']);
    }

    public function serials(Request $request, int $record): JsonResponse
    {
        $data = $request->validate(['item_type' => ['required', 'in:fuel,electric,cng'], 'search' => ['nullable', 'string', 'max:100'], 'invoice_id' => ['nullable', 'integer']]);
        $seller = $request->user();
        $allocations = collect();
        if (! empty($data['invoice_id'])) {
            abort_unless($seller->hasModulePermission('sales-invoice', 'edit'), 403);
            $invoice = Invoice::query()->visibleTo($seller)->where('kind', 'sale')->whereKey($data['invoice_id'])->firstOrFail();
            $seller = $invoice->creator;
            $allocations = app(SaleStock::class)->allocations($invoice)->keyBy('stock_unit_id');
        } else {
            abort_unless($seller->hasModulePermission('sales-invoice', 'create'), 403);
        }
        $units = StockUnit::query()->where('item_id', $record)->where('item_type', $data['item_type'])
            ->where(fn ($query) => $query->where(fn ($query) => $query->heldBy($seller)->available())->orWhereIn('id', $allocations->keys()))
            ->when($data['search'] ?? null, fn ($query, $term) => $query->where(fn ($query) => $query->where('serial_number', 'like', '%'.$term.'%')->orWhere('rto_serial_number', 'like', '%'.$term.'%')))
            ->withMax('movements', 'id')->orderBy('serial_number')->limit(500)->get();
        $selected = $allocations->keys()->diff($units->pluck('id'));
        $units = $units->merge(StockUnit::query()->where('item_id', $record)->where('item_type', $data['item_type'])->whereIn('id', $selected)->withMax('movements', 'id')->get());

        return response()->json($units->map(fn ($unit) => ['id' => $unit->id, 'serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number,
            'invoice_line_id' => $allocations->get($unit->id)?->invoice_line_id,
            'locked' => $allocations->has($unit->id) && ! app(SaleStock::class)->canReverse($allocations[$unit->id], $unit)]));
    }

    public function partySummary(Request $request, int $record): JsonResponse
    {
        abort_unless(collect(['purchase', 'smart-purchase', 'sales-invoice', 'estimate-quotation', 'delivery-challan', 'payout', 'payment-in'])->contains(fn ($module) => $request->user()->canAccessModule($module)), 403);
        $party = Party::query()->visibleTo($request->user())->where('business_record_id', $record)->firstOrFail();

        return response()->json($party->financialSummary($request->user()) + ['opening' => $party->opening_balance_paise, 'opening_type' => $party->opening_balance_type]);
    }

    /** @return Collection<int, BusinessRecord> */
    private function parties(Request $request): Collection
    {
        return BusinessRecord::query()->visibleTo($request->user())->where('module', 'parties')->orderBy('name')->get();
    }
}
