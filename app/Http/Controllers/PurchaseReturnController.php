<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\PostPurchaseReturn;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PurchaseDocument;
use App\Models\StockUnit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PurchaseReturnController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('purchase-return', 'view'), 403);
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'search' => ['nullable', 'string', 'max:100']]);
        $q = PurchaseDocument::query()->visibleTo($request->user())->where('module', 'purchase-return')->with(['party', 'invoice']);
        $q->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('document_date', '>=', $d))->when($data['to'] ?? null, fn ($q, $d) => $q->whereDate('document_date', '<=', $d))->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('number', 'like', '%'.$s.'%')->orWhereHas('invoice', fn ($q) => $q->where('number', 'like', '%'.$s.'%'))->orWhereHas('party', fn ($q) => $q->where('name', 'like', '%'.$s.'%'))));

        return view('invoices.documents', ['title' => 'Purchase returns', 'module' => 'purchase-return', 'documents' => $q->latest('id')->paginate(20)->withQueryString()]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('purchase-return', 'create'), 403);

        return view('invoices.return-form', ['title' => 'Return purchased serials', 'parties' => BusinessRecord::query()->visibleTo($request->user())->where('module', 'parties')->orderBy('name')->get(), 'token' => old('submission_token', (string) Str::uuid())]);
    }

    public function options(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasModulePermission('purchase-return', 'create'), 403);
        $data = $request->validate(['party_id' => ['required', 'integer'], 'invoice_id' => ['nullable', 'integer']]);
        abort_unless(BusinessRecord::query()->visibleTo($request->user())->where('module', 'parties')->whereKey($data['party_id'])->exists(), 404);
        $query = Invoice::query()->visibleTo($request->user())->where('kind', 'purchase')->where('party_id', $data['party_id']);
        if (empty($data['invoice_id'])) {
            return response()->json($query->with('sourceDocument')->latest('invoice_date')->get()->map(fn ($i) => ['id' => $i->id, 'number' => $i->number, 'date' => $i->invoice_date->format('d M Y'), 'total' => $i->total_paise, 'source' => $i->sourceDocument?->number]));
        }
        $invoice = $query->with('lines')->whereKey($data['invoice_id'])->firstOrFail();
        $holder = Party::query()->where('user_id', $invoice->created_by)->value('business_record_id');

        return response()->json($invoice->lines->map(function ($line) use ($holder): array {
            $units = StockUnit::query()->where('source_record_id', $line->business_record_id)->where('status', '!=', 'void')->orderBy('serial_number')->get();

            return ['line_id' => $line->id, 'name' => $line->item_name, 'type' => $line->item_type, 'purchased' => $line->quantity, 'returned' => $units->where('status', 'returned')->count(), 'amount' => $line->total_paise, 'quantity' => 0, 'selected' => [], 'serials' => $units->map(fn ($u) => ['id' => $u->id, 'serial_number' => $u->serial_number, 'rto_serial_number' => $u->rto_serial_number, 'available' => $u->status === 'in_stock' && $u->holder_party_id === $holder && ! $u->activationClaim()->exists(), 'status' => $u->status === 'returned' ? 'Returned' : ($u->status === 'in_stock' && $u->holder_party_id === $holder && ! $u->activationClaim()->exists() ? 'Available' : 'Sold / transferred')])];
        }));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasModulePermission('purchase-return', 'create'), 403);
        $request->merge(['lines' => json_decode($request->input('lines_payload', '[]'), true)]);
        $data = $request->validate(['submission_token' => ['required', 'uuid'], 'party_id' => ['required', 'integer'], 'invoice_id' => ['required', 'integer'], 'return_date' => ['required', 'date', 'before_or_equal:today'], 'notes' => ['nullable', 'string', 'max:5000'], 'lines' => ['required', 'array', 'min:1', 'max:50'], 'lines.*.line_id' => ['required', 'integer', 'distinct'], 'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:500'], 'lines.*.stock_unit_ids' => ['required', 'array', 'min:1', 'max:500'], 'lines.*.stock_unit_ids.*' => ['required', 'integer', 'distinct']]);
        $return = app(PostPurchaseReturn::class)->execute($request->user(), $data);

        return redirect()->route('purchase-returns.show', $return->id)->with('success', 'Return posted. Selected serials removed from stock and supplier credit applied to invoice.');
    }

    public function show(Request $request, int $document): View
    {
        abort_unless($request->user()->hasModulePermission('purchase-return', 'view'), 403);
        $doc = PurchaseDocument::query()->visibleTo($request->user())->where('module', 'purchase-return')->with(['party', 'creator', 'invoice'])->findOrFail($document);

        return view('invoices.document-show', ['title' => $doc->number, 'module' => 'purchase-return', 'document' => $doc]);
    }
}
