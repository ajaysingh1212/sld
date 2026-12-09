<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\PostInvoicePayment;
use App\DataTable;
use App\Http\Requests\SaveInvoicePaymentRequest;
use App\Models\BankAccount;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function index(Request $request, string $module): View|RedirectResponse
    {
        abort_unless($request->user()->canAccessModule($module), 403);
        if (! $request->user()->hasModulePermission($module, 'view')) {
            return redirect()->route('payments.create', ['module' => $module]);
        }
        $filters = DataTable::filters($request, ['payment_date', 'amount_paise', 'number'], 'payment_date', 'desc');
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'party_id' => ['nullable', 'integer']]);
        $query = InvoicePayment::query()->whereHas('invoice', fn ($invoices) => $invoices->visibleTo($request->user())->where('kind', $module === 'payout' ? 'purchase' : 'sale')->when($data['party_id'] ?? null, fn ($query, $id) => $query->where('party_id', $id)));
        $query->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('payment_date', '>=', $date))->when($data['to'] ?? null, fn ($query, $date) => $query->whereDate('payment_date', '<=', $date));
        if ($filters['search']) {
            $query->where(fn ($query) => $query->where('number', 'like', '%'.$filters['search'].'%')->orWhere('reference', 'like', '%'.$filters['search'].'%')->orWhereHas('invoice', fn ($invoice) => $invoice->where('number', 'like', '%'.$filters['search'].'%')));
        }

        return view('payments.index', ['title' => $module === 'payout' ? 'Payment out' : 'Payment in', 'module' => $module, 'filters' => $filters, 'payments' => $query->with(['invoice.party', 'bank.record', 'creator'])->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString()]);
    }

    public function create(Request $request, string $module): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'create'), 403);

        return view('payments.form', ['title' => $module === 'payout' ? 'Record payment out' : 'Record payment in', 'module' => $module, 'parties' => BusinessRecord::query()->visibleTo($request->user())->where('module', 'parties')->orderBy('name')->get(), 'banks' => BankAccount::query()->visibleTo($request->user())->with('record')->get(), 'token' => old('submission_token', (string) Str::uuid())]);
    }

    public function options(Request $request, string $module): JsonResponse
    {
        abort_unless($request->user()->hasModulePermission($module, 'create'), 403);
        $data = $request->validate(['party_id' => ['required', 'integer']]);
        abort_unless(BusinessRecord::query()->visibleTo($request->user())->where('module', 'parties')->whereKey($data['party_id'])->exists(), 404);

        return response()->json(Invoice::query()->visibleTo($request->user())->where('party_id', $data['party_id'])->where('kind', $module === 'payout' ? 'purchase' : 'sale')->whereRaw('total_paise > paid_paise + returned_paise')->orderBy('invoice_date')->get()->map(fn (Invoice $invoice) => ['id' => $invoice->id, 'number' => $invoice->number, 'total' => $invoice->total_paise, 'paid' => $invoice->paid_paise, 'outstanding' => $invoice->outstanding(), 'date' => $invoice->invoice_date->format('Y-m-d')]));
    }

    public function store(SaveInvoicePaymentRequest $request, string $module): RedirectResponse
    {
        app(PostInvoicePayment::class)->execute($request->user(), $module, $request->validated());

        return redirect()->route('payments.index', ['module' => $module])->with('success', 'Payment allocated to the invoice. Bank and party balances are updated.');
    }
}
