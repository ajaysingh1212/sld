<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\InvoiceTotals;
use App\DataTable;
use App\Models\Activity;
use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\BusinessRecord;
use App\Models\UserGroup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BankController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('bank-accounts', 'view'), 403);

        return view('banks.index', ['title' => 'Bank & cash accounts', 'module' => 'bank-accounts', 'banks' => BankAccount::query()->visibleTo($request->user())->with('record')->get()]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('bank-accounts', 'create'), 403);

        return $this->form($request, new BankAccount);
    }

    public function edit(Request $request, int $record): View
    {
        abort_unless($request->user()->hasModulePermission('bank-accounts', 'edit'), 403);

        return $this->form($request, BankAccount::query()->visibleTo($request->user())->where('business_record_id', $record)->firstOrFail());
    }

    public function show(Request $request, int $record): View
    {
        abort_unless($request->user()->hasModulePermission('bank-accounts', 'view'), 403);

        return $this->form($request, BankAccount::query()->visibleTo($request->user())->where('business_record_id', $record)->firstOrFail(), true);
    }

    private function form(Request $request, BankAccount $bank, bool $readOnly = false): View
    {
        return view('banks.form', ['title' => $readOnly ? 'Bank account' : ($bank->exists ? 'Edit bank account' : 'Create bank / cash account'), 'module' => 'bank-accounts', 'bank' => $bank, 'readOnly' => $readOnly, 'groups' => ($request->user()->isAdministrator() ? UserGroup::query() : $request->user()->groups())->orderBy('name')->get()]);
    }

    public function save(Request $request, ?int $record = null): RedirectResponse
    {
        abort_unless($request->user()->hasModulePermission('bank-accounts', $record ? 'edit' : 'create'), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:180'], 'opening_balance' => ['required', 'numeric', 'min:0', 'max:1000000000', 'decimal:0,2'], 'account_number' => ['nullable', 'string', 'max:40'], 'ifsc' => ['nullable', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'], 'user_group_id' => ['nullable', 'integer', 'exists:user_groups,id'], 'allow_overdraft' => ['boolean']]);
        DB::transaction(function () use ($request, $record, $data): void {
            $bank = $record ? BankAccount::query()->visibleTo($request->user())->where('business_record_id', $record)->lockForUpdate()->firstOrFail() : new BankAccount;
            $group = empty($data['user_group_id']) ? null : (int) $data['user_group_id'];
            if ($group && ! $request->user()->isAdministrator()) {
                abort_unless($request->user()->groups()->whereKey($group)->exists(), 403);
            }
            $opening = InvoiceTotals::paise($data['opening_balance']);
            if ($bank->exists && $bank->entries()->exists() && ($opening !== $bank->opening_balance_paise || $group !== $bank->record->user_group_id)) {
                throw ValidationException::withMessages(['opening_balance' => 'Opening balance and sharing are retained after the account has transactions.']);
            }
            $entry = $bank->exists ? $bank->record : new BusinessRecord;
            if ($entry->exists && $group !== $entry->user_group_id) {
                abort_unless($request->user()->isAdministrator() || $entry->created_by === $request->user()->id, 403);
            }
            $entry->forceFill(['module' => 'bank-accounts', 'name' => $data['name'], 'record_date' => $entry->record_date ?? today(), 'status' => 'posted', 'created_by' => $entry->created_by ?? $request->user()->id, 'updated_by' => $request->user()->id, 'user_group_id' => $group, 'rate_paise' => $opening])->save();
            $bank = BankAccount::query()->where('business_record_id', $entry->id)->sole();
            $bank->update(['opening_balance_paise' => $opening, 'balance_paise' => $bank->entries()->exists() ? $bank->balance_paise : $opening, 'account_number' => $data['account_number'] ?? null, 'ifsc' => strtoupper($data['ifsc'] ?? ''), 'allow_overdraft' => $data['allow_overdraft'] ?? false]);
            Activity::record($request->user(), 'Bank account saved', $entry, null, $bank->toArray());
        });

        return redirect()->route('banks.index')->with('success', 'Bank account saved.');
    }

    public function destroy(Request $request, int $record): RedirectResponse
    {
        abort_unless($request->user()->hasModulePermission('bank-accounts', 'delete'), 403);
        DB::transaction(function () use ($request, $record): void {
            $bank = BankAccount::query()->visibleTo($request->user())->where('business_record_id', $record)->lockForUpdate()->firstOrFail();
            if ($bank->entries()->exists()) {
                throw ValidationException::withMessages(['record' => 'Bank accounts with transaction history are retained.']);
            }
            $bank->record->delete();
        });

        return back()->with('success', 'Bank account deleted.');
    }

    public function entries(Request $request, string $module): View
    {
        abort_unless($request->user()->hasModulePermission($module, 'view'), 403);
        $filters = DataTable::filters($request, ['entry_date', 'amount_paise', 'created_at'], 'entry_date', 'desc');
        $data = $request->validate(['bank_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $query = BankEntry::query()->whereHas('bank', fn ($banks) => $banks->visibleTo($request->user()))->when($data['bank_id'] ?? null, fn ($query, $id) => $query->where('bank_account_id', $id))->when($data['from'] ?? null, fn ($query, $date) => $query->whereDate('entry_date', '>=', $date))->when($data['to'] ?? null, fn ($query, $date) => $query->whereDate('entry_date', '<=', $date));
        $query->when($filters['search'], fn ($query, $term) => $query->whereHas('payment', fn ($payments) => $payments->where('number', 'like', '%'.$term.'%')->orWhere('reference', 'like', '%'.$term.'%')));

        return view('banks.entries', ['title' => 'Bank transactions', 'module' => $module, 'filters' => $filters, 'banks' => BankAccount::query()->visibleTo($request->user())->with('record')->get(), 'entries' => $query->with(['bank.record', 'payment.invoice.party', 'creator'])->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString()]);
    }
}
