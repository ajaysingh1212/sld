<?php

namespace App\Http\Controllers;

use App\BiharLocations;
use App\DataTable;
use App\Http\Requests\SavePartyRequest;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PartyController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canAccessModule('parties'), 403);
        $canView = $user->hasModulePermission('parties', 'view');
        if (! $canView && ! $user->hasModulePermission('parties', 'edit') && ! $user->hasModulePermission('parties', 'delete')) {
            return redirect()->route('workspace.create', 'parties');
        }
        $filters = DataTable::filters($request, $canView ? ['name', 'type', 'party_group_id', 'district', 'opening_balance_paise', 'created_at'] : ['name'], $canView ? 'party_group_id' : 'name');
        $data = $request->validate([
            'party_group_id' => ['nullable', 'integer'], 'type' => ['nullable', Rule::in(['party', 'buyer'])],
            'district' => ['nullable', Rule::in(BiharLocations::districts())],
            'city' => ['nullable', Rule::in(BiharLocations::cities($request->string('district')->toString()))],
            'role_id' => ['nullable', 'integer'], 'balance' => ['nullable', Rule::in(['receivable', 'payable', 'zero'])],
            'gst_registration' => ['nullable', Rule::in(['unregistered', 'regular', 'composition'])],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $query = Party::query()->visibleTo($user);
        if ($filters['search'] !== '') {
            $query->where(function (Builder $query) use ($filters, $canView): void {
                foreach ($canView ? ['name', 'reference', 'phone', 'contact_person', 'contact_email', 'gstin', 'city'] : ['name'] as $column) {
                    $query->orWhere($column, 'like', '%'.$filters['search'].'%');
                }
            });
        }
        if ($canView) {
            foreach (['party_group_id', 'type', 'district', 'city', 'gst_registration'] as $column) {
                $query->when($data[$column] ?? null, fn (Builder $query, string $value) => $query->where($column, $value));
            }
            $query->when($data['role_id'] ?? null, fn (Builder $query, string $id) => $query->whereHas('user', fn (Builder $users) => $users->where('role_id', $id)));
            $query->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date));
            $query->when($data['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date));
            if (! empty($data['balance'])) {
                $query->where('opening_balance_paise', $data['balance'] === 'zero' ? '=' : '>', 0);
                if ($data['balance'] !== 'zero') {
                    $query->where('opening_balance_type', $data['balance']);
                }
            }
        }

        return view('parties.index', [
            'title' => 'Parties', 'module' => 'parties', 'filters' => $filters, 'canView' => $canView,
            'parties' => (clone $query)->with(['partyGroup', 'user.role'])->orderBy($filters['sort'], $filters['direction'])->orderBy('name')->orderBy('id')->paginate($filters['per_page'])->withQueryString(),
            'count' => (clone $query)->count(),
            'receivable' => $canView ? (clone $query)->where('opening_balance_type', 'receivable')->sum('opening_balance_paise') : 0,
            'payable' => $canView ? (clone $query)->where('opening_balance_type', 'payable')->sum('opening_balance_paise') : 0,
            'partyGroups' => BusinessRecord::query()->visibleTo($user)->where('module', 'party-groups')->orderBy('name')->get(),
            'roles' => Role::query()->whereNotIn('system_key', ['super-admin', 'admin'])->orWhereNull('system_key')->orderBy('name')->get(),
            'districts' => BiharLocations::districts(), 'cities' => BiharLocations::cities($request->string('district')->toString()),
        ]);
    }

    public function locations(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAccessModule('parties'), 403);
        $data = $request->validate(['district' => ['required', Rule::in(BiharLocations::districts())]]);

        return response()->json(BiharLocations::cities($data['district']));
    }

    public function create(Request $request): View
    {
        $this->authorizeAction($request, 'create');

        return $this->form($request, new Party(['type' => 'buyer', 'state' => 'Bihar', 'gst_registration' => 'unregistered', 'opening_balance_type' => 'receivable']));
    }

    public function edit(Request $request, int $record): View
    {
        $this->authorizeAction($request, 'edit');

        return $this->form($request, $this->findParty($request, $record));
    }

    public function show(Request $request, int $record): View
    {
        $this->authorizeAction($request, 'view');
        $party = $this->findParty($request, $record)->load(['partyGroup', 'user.role', 'record.creator', 'record.group']);

        return view('parties.show', ['title' => $party->name, 'module' => 'parties', 'party' => $party, 'financial' => $party->financialSummary($request->user()),
            'invoices' => Invoice::query()->visibleTo($request->user())->where('party_id', $record)->with(['creator', 'payments.creator', 'payments.bank.record', 'returns.creator', 'salesReturns.creator', 'salesReturns.creditNote'])->orderByDesc('invoice_date')->orderByDesc('id')->paginate(25)->withQueryString()]);
    }

    public function store(SavePartyRequest $request): RedirectResponse
    {
        return $this->save($request);
    }

    public function update(SavePartyRequest $request, int $record): RedirectResponse
    {
        return $this->save($request, $record);
    }

    public function destroy(Request $request, int $record): RedirectResponse
    {
        $this->authorizeAction($request, 'delete');
        DB::transaction(function () use ($request, $record): void {
            $party = $this->findParty($request, $record, true);
            if ($party->user_id || BusinessRecord::withTrashed()->where('party_id', $record)->exists()) {
                throw ValidationException::withMessages(['record' => 'This party has a login account or transaction history and cannot be deleted.']);
            }
            $before = $party->toArray();
            $party->record->delete();
            $party->delete();
            Activity::record($request->user(), 'Deleted', $party, $before);
        });

        return redirect()->route('workspace.index', 'parties')->with('success', 'Party deleted.');
    }

    private function authorizeAction(Request $request, string $action): void
    {
        abort_unless($request->user()->hasModulePermission('parties', $action), 403);
    }

    private function findParty(Request $request, int $record, bool $lock = false): Party
    {
        return Party::query()->visibleTo($request->user())->with(['record', 'user'])->where('business_record_id', $record)->when($lock, fn (Builder $query) => $query->lockForUpdate())->firstOrFail();
    }

    private function form(Request $request, Party $party): View
    {
        $user = $request->user();

        return view('parties.form', [
            'title' => $party->exists ? 'Edit party' : 'Create party', 'module' => 'parties', 'party' => $party,
            'partyGroups' => BusinessRecord::query()->visibleTo($user)->where('module', 'party-groups')->orderBy('name')->get(),
            'sharingGroups' => ($user->isAdministrator() ? UserGroup::query() : $user->groups())->orderBy('name')->get(),
            'roles' => Role::query()->orderBy('name')->get()->filter(fn (Role $role): bool => $this->canAssignRole($user, $role)),
            'districts' => BiharLocations::districts(), 'cities' => BiharLocations::cities(is_string(old('district', $party->district)) ? old('district', $party->district) : null),
        ]);
    }

    private function canAssignRole(User $actor, Role $role): bool
    {
        if ($role->isProtected()) {
            return false;
        }
        if ($actor->isAdministrator()) {
            return true;
        }
        foreach ($role->effectivePermissions() as $module => $actions) {
            foreach ($actions as $action) {
                if (! $actor->hasModulePermission($module, $action)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function save(SavePartyRequest $request, ?int $recordId = null): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($request, $recordId, $data): void {
            $actor = $request->user();
            $party = $recordId ? $this->findParty($request, $recordId, true) : new Party;
            $before = $party->exists ? $party->toArray() : null;
            if ($party->user && ($party->user_id === $actor->id || ($party->user->role && ! $this->canAssignRole($actor, $party->user->role)))) {
                abort(403);
            }
            if ($party->user_id && $data['type'] === 'buyer') {
                throw ValidationException::withMessages(['type' => 'A party with a login account cannot be converted to a buyer.']);
            }
            $groupId = empty($data['user_group_id']) ? null : (int) $data['user_group_id'];
            if ($groupId && ! $actor->isAdministrator()) {
                abort_unless($actor->groups()->whereKey($groupId)->exists(), 403);
            }
            if ($party->exists && $party->record->user_group_id !== $groupId) {
                abort_unless($actor->isAdministrator() || $party->record->created_by === $actor->id, 403);
                if (BusinessRecord::withTrashed()->where('party_id', $recordId)->exists()) {
                    throw ValidationException::withMessages(['user_group_id' => 'Sharing cannot change while the party has transaction history.']);
                }
            }
            if (! empty($data['party_group_id'])) {
                abort_unless(BusinessRecord::query()->visibleTo($actor)->where('module', 'party-groups')->whereKey($data['party_group_id'])->exists(), 403);
            }
            $account = $party->user;
            if ($data['type'] === 'party') {
                $role = Role::query()->whereKey($data['role_id'])->sole();
                abort_unless($this->canAssignRole($actor, $role), 403);
                $account ??= new User;
                $account->forceFill(['name' => $data['name'], 'email' => $data['email'], 'role_id' => $role->id]);
                if (! empty($data['password'])) {
                    $account->password = $data['password'];
                }
                $account->save();
            }
            $record = $party->exists ? $party->record : new BusinessRecord;
            $record->forceFill([
                'module' => 'parties', 'name' => $data['name'], 'reference' => $record->exists ? $record->reference : Party::generateReference(),
                'record_date' => $record->record_date ?? today(), 'status' => 'posted',
                'created_by' => $record->created_by ?? $actor->id, 'updated_by' => $actor->id,
                'user_group_id' => $groupId, 'notes' => $data['notes'] ?? null,
            ])->save();
            if (! $party->exists) {
                $party = Party::query()->where('business_record_id', $record->id)->sole();
            }
            $party->fill(Arr::except($data, ['role_id', 'email', 'password', 'password_confirmation', 'user_group_id', 'opening_balance', 'credit_limit']));
            $party->forceFill([
                'business_record_id' => $record->id, 'user_id' => $account?->id,
                'party_group_id' => empty($data['party_group_id']) ? null : (int) $data['party_group_id'],
                'opening_balance_paise' => (int) round((float) ($data['opening_balance'] ?? 0) * 100),
                'credit_limit_paise' => (int) round((float) ($data['credit_limit'] ?? 0) * 100),
                'credit_days' => (int) ($data['credit_days'] ?? 0),
            ])->save();
            Activity::record($actor, $recordId ? 'Updated' : 'Created', $party, $before, $party->toArray());
        }, 3);

        return redirect()->route('workspace.index', 'parties')->with('success', 'Party saved successfully.');
    }
}
