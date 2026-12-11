<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\PostSalesReturn;
use App\Actions\Inventory\SalesReturnStock;
use App\Actions\Inventory\SaleStock;
use App\DataTable;
use App\Http\Requests\SaveSalesReturnRequest;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\PurchaseDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SalesReturnController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()->canAccessModule('sales-return'), 403);
        if (! $request->user()->hasModulePermission('sales-return', 'view')) {
            return redirect()->route('sales-returns.create');
        }
        $filters = DataTable::filters($request, ['document_date', 'number', 'total_paise'], 'document_date', 'desc');
        $dates = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $query = PurchaseDocument::query()->visibleTo($request->user())->where('module', 'sales-return')->with(['party', 'invoice', 'creator', 'creditNote']);
        $query->when($dates['from'] ?? null, fn ($q, $date) => $q->whereDate('document_date', '>=', $date))
            ->when($dates['to'] ?? null, fn ($q, $date) => $q->whereDate('document_date', '<=', $date));
        if ($filters['search']) {
            $query->where(fn ($q) => $q->where('number', 'like', '%'.$filters['search'].'%')
                ->orWhereHas('party', fn ($q) => $q->where('name', 'like', '%'.$filters['search'].'%'))
                ->orWhereHas('invoice', fn ($q) => $q->where('number', 'like', '%'.$filters['search'].'%')));
        }

        return view('sales-returns.index', ['title' => 'Sales returns', 'filters' => $filters,
            'documents' => $query->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString()]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('sales-return', 'create'), 403);
        $partyIds = Invoice::query()->visibleTo($request->user())->where('kind', 'sale')->select('party_id');

        return view('sales-returns.form', ['title' => 'Create sales return',
            'parties' => BusinessRecord::query()->where('module', 'parties')->whereIn('id', $partyIds)->orderBy('name')->get(),
            'token' => old('submission_token', (string) Str::uuid())]);
    }

    public function options(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasModulePermission('sales-return', 'create'), 403);
        $data = $request->validate(['party_id' => ['required', 'integer'], 'invoice_id' => ['nullable', 'integer']]);
        $query = Invoice::query()->visibleTo($request->user())->where('kind', 'sale')->where('party_id', $data['party_id']);
        if (empty($data['invoice_id'])) {
            return response()->json($query->orderByDesc('invoice_date')->orderByDesc('id')->get()->map(fn (Invoice $invoice) => [
                'id' => $invoice->id, 'number' => $invoice->number, 'date' => $invoice->invoice_date->format('d M Y'),
                'total' => $invoice->total_paise, 'returned' => $invoice->returned_paise,
            ]));
        }

        return DB::transaction(function () use ($query, $data): JsonResponse {
            $invoice = $query->lockForUpdate()->whereKey($data['invoice_id'])->firstOrFail();
            app(SaleStock::class)->ensure($invoice);

            return response()->json(['revision' => $invoice->revision, 'date' => $invoice->invoice_date->toDateString(),
                'total' => $invoice->total_paise, 'returned' => $invoice->returned_paise,
                'outstanding' => $invoice->outstanding(), 'lines' => app(SalesReturnStock::class)->lines($invoice)]);
        }, 3);
    }

    public function store(SaveSalesReturnRequest $request): RedirectResponse
    {
        $document = app(PostSalesReturn::class)->execute($request->user(), $request->validated());

        $destination = $request->user()->hasModulePermission('sales-return', 'view')
            ? redirect()->route('sales-returns.show', $document->id) : redirect()->route('sales-returns.create');

        return $destination->with('success', 'Sales return and credit note posted. Selected serials are back in the original seller stock and invoice credit is applied.');
    }

    public function entry(Request $request, int $record): RedirectResponse
    {
        abort_unless($request->user()->hasModulePermission('sales-return', 'view'), 403);
        BusinessRecord::query()->visibleTo($request->user())->where('module', 'sales-return')->findOrFail($record);
        $documentId = DB::table('sales_return_units')->join('stock_movements', 'stock_movements.id', '=', 'sales_return_units.inbound_movement_id')
            ->where('stock_movements.business_record_id', $record)->value('purchase_document_id');
        $document = PurchaseDocument::query()->visibleTo($request->user())->where('module', 'sales-return')->whereKey($documentId)->firstOrFail();

        return redirect()->route('sales-returns.show', $document->id);
    }

    public function show(Request $request, int $document): View
    {
        abort_unless($request->user()->hasModulePermission('sales-return', 'view'), 403);
        $document = PurchaseDocument::query()->visibleTo($request->user())->where('module', 'sales-return')->with(['party.partyProfile', 'invoice', 'creator', 'creditNote'])->findOrFail($document);

        return view('sales-returns.show', ['title' => $document->number, 'document' => $document]);
    }
}
