<?php

namespace App\Http\Controllers;

use App\Actions\Inventory\RecordStockMovement;
use App\DataTable;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\InvoiceLine;
use App\Models\InvoicePayment;
use App\Models\Item;
use App\Models\Party;
use App\Models\UserGroup;
use App\ModuleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function dashboard(Request $request): View
    {
        $user = $request->user();
        $allowed = array_keys(array_filter(ModuleCatalog::all(), fn (string $label, string $module): bool => $user->hasModulePermission($module, 'view'), ARRAY_FILTER_USE_BOTH));
        $query = BusinessRecord::query()->visibleTo($user)->whereIn('module', $allowed);
        $posted = (clone $query)->where('status', 'posted');
        $sales = (clone $posted)->where('module', 'sales-invoice')->sum('total_paise');
        $purchases = (clone $posted)->whereIn('module', ['purchase', 'smart-purchase'])->sum('total_paise');
        $recent = (clone $query)->with(['creator', 'group'])->latest()->limit(7)->get();
        $trend = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $day = today()->subDays($offset);
            $trend[] = [
                'day' => $day->format('D'),
                'sales' => (clone $posted)->where('module', 'sales-invoice')->whereDate('record_date', $day)->sum('total_paise') / 100,
                'purchase' => (clone $posted)->whereIn('module', ['purchase', 'smart-purchase'])->whereDate('record_date', $day)->sum('total_paise') / 100,
            ];
        }

        return view('dashboard', compact('sales', 'purchases', 'recent', 'trend') + [
            'parties' => (clone $query)->where('module', 'parties')->count(),
            'items' => (clone $query)->where('module', 'items')->count(),
            'drafts' => (clone $query)->where('status', 'draft')->whereIn('module', array_keys(ModuleCatalog::stockDirections()))->count(),
        ]);
    }

    public function index(Request $request, string $module): View|RedirectResponse
    {
        $title = ModuleCatalog::label($module);
        abort_if(ModuleCatalog::isAccess($module), 404);
        $user = $request->user();
        abort_unless($user->canAccessModule($module), 403);
        $canView = $user->hasModulePermission($module, 'view');
        if (! $canView) {
            if (! $user->hasModulePermission($module, 'edit') && ! $user->hasModulePermission($module, 'delete') && $user->hasModulePermission($module, 'create') && ! ModuleCatalog::isReport($module)) {
                return redirect()->route('workspace.create', $module);
            }
            abort_if(ModuleCatalog::isReport($module), 403);
        }
        $isStock = in_array($module, ['current-stocks', 'party-stocks-check'], true);
        $sortColumns = $isStock ? ['name', 'in', 'out', 'balance'] : ($canView ? ['name', 'reference', 'record_date', 'status', 'total_paise', 'module', 'created_at'] : ['name', 'reference']);
        $filters = DataTable::filters($request, $sortColumns, $isStock || ! $canView ? 'name' : 'record_date', $isStock || ! $canView ? 'asc' : 'desc');
        $dates = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'party_id' => ['nullable', 'integer'],
        ]);
        $report = ModuleCatalog::isReport($module);
        $query = BusinessRecord::query()->visibleTo($user);
        if ($report) {
            $query->where('status', 'posted')->whereIn('module', $this->reportSources($module))->whereDoesntHave('salesReturn');
        } else {
            $query->where('module', $module);
        }
        if ($filters['search'] !== '') {
            $query->where(function (Builder $query) use ($filters, $isStock): void {
                if ($isStock) {
                    $query->whereHas('item', fn (Builder $itemQuery) => $itemQuery->where('name', 'like', '%'.$filters['search'].'%')->orWhere('reference', 'like', '%'.$filters['search'].'%'));
                } else {
                    $query->where('name', 'like', '%'.$filters['search'].'%')->orWhere('reference', 'like', '%'.$filters['search'].'%');
                }
            });
        }
        $query->when($dates['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('record_date', '>=', $date));
        $query->when($dates['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('record_date', '<=', $date));
        $query->when($dates['party_id'] ?? null, fn (Builder $query, int $id) => $query->where('party_id', $id));
        $stockRows = null;
        $records = null;
        if ($isStock) {
            $rows = (clone $query)->with('item')->get()->groupBy('item_id')->map(function ($rows): array {
                $incoming = $rows->filter(fn (BusinessRecord $record): bool => ModuleCatalog::stockDirections()[$record->module] > 0)->sum('quantity');
                $outgoing = $rows->filter(fn (BusinessRecord $record): bool => ModuleCatalog::stockDirections()[$record->module] < 0)->sum('quantity');

                return ['name' => $rows->first()->item->name ?? 'Unavailable item', 'in' => $incoming, 'out' => $outgoing, 'balance' => $incoming - $outgoing];
            })->sortBy($filters['sort'], SORT_NATURAL | SORT_FLAG_CASE, $filters['direction'] === 'desc')->values();
            $stockRows = new LengthAwarePaginator(
                $rows->forPage($filters['page'], $filters['per_page'])->values(),
                $rows->count(), $filters['per_page'], $filters['page'],
                ['path' => $request->url(), 'query' => $request->query()],
            );
        } else {
            $records = (clone $query)->with(['creator', 'group'])->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString();
        }

        return view('workspace.index', [
            'title' => $title, 'module' => $module, 'report' => $report, 'stockRows' => $stockRows, 'records' => $records, 'filters' => $filters,
            'total' => $canView ? (clone $query)->sum('total_paise') : 0,
            'parties' => $report ? BusinessRecord::query()->visibleTo($user)->where('module', 'parties')->orderBy('name')->get() : collect(),
            'notice' => $this->reportNotice($module),
        ]);
    }

    public function create(Request $request, string $module): View
    {
        $this->authorizeAction($request, $module, 'create');

        return $this->form($request, $module, new BusinessRecord(['record_date' => today(), 'status' => 'draft']));
    }

    public function show(Request $request, string $module, int $record): View
    {
        $this->authorizeAction($request, $module, 'view');
        $entry = $this->findRecord($request, $module, $record);

        return view('workspace.show', ['record' => $entry->load(['creator', 'group', 'item', 'party']), 'module' => $module, 'title' => $entry->name]);
    }

    public function edit(Request $request, string $module, int $record): View
    {
        $this->authorizeAction($request, $module, 'edit');

        $entry = $this->findRecord($request, $module, $record);
        if ($entry->salesReturn()->exists()) {
            throw ValidationException::withMessages(['record' => 'Credit notes linked to posted sales returns are retained with their original amount.']);
        }

        return $this->form($request, $module, $entry);
    }

    public function store(Request $request, string $module): RedirectResponse
    {
        $this->authorizeAction($request, $module, 'create');
        $this->saveRecord($request, $module);

        return redirect()->route('workspace.index', $module)->with('success', 'Record created. Your sharing and access rules have been applied.');
    }

    public function update(Request $request, string $module, int $record): RedirectResponse
    {
        $this->authorizeAction($request, $module, 'edit');
        $this->saveRecord($request, $module, $record);

        return redirect()->route('workspace.index', $module)->with('success', 'Record updated. Changes are saved in the activity log.');
    }

    public function destroy(Request $request, string $module, int $record): RedirectResponse
    {
        $this->authorizeAction($request, $module, 'delete');
        DB::transaction(function () use ($request, $module, $record): void {
            $entry = $this->findRecord($request, $module, $record, true);
            if ($entry->salesReturn()->exists()) {
                throw ValidationException::withMessages(['record' => 'Credit notes linked to posted sales returns cannot be deleted.']);
            }
            if (InvoiceLine::query()->where('business_record_id', $entry->id)->exists() || InvoicePayment::query()->where('business_record_id', $entry->id)->exists()) {
                throw ValidationException::withMessages(['record' => 'Posted invoices and payment allocations are retained for the ledger.']);
            }
            if ($entry->stockMovements()->exists()) {
                throw ValidationException::withMessages(['record' => 'Posted serial stock entries are retained. Use a return entry to reverse a movement.']);
            }
            if ($module === 'party-groups' && Party::withTrashed()->where('party_group_id', $entry->id)->exists()) {
                throw ValidationException::withMessages(['record' => 'This group is assigned to parties and cannot be deleted.']);
            }
            if (BusinessRecord::query()->where(fn (Builder $query) => $query->where('item_id', $entry->id)->orWhere('party_id', $entry->id))->exists()) {
                throw ValidationException::withMessages(['record' => 'This record is used by transactions and cannot be deleted.']);
            }
            $this->lockStockItem($entry->item_id);
            $before = $entry->toArray();
            $entry->delete();
            $this->validateStock($entry->item_id);
            Activity::record($request->user(), 'Deleted', $entry, $before);
        });

        return back()->with('success', 'Record deleted. The audit history is retained.');
    }

    private function authorizeAction(Request $request, string $module, string $action): void
    {
        ModuleCatalog::label($module);
        abort_if(ModuleCatalog::isReport($module) || ModuleCatalog::isAccess($module), 404);
        abort_unless($request->user()->hasModulePermission($module, $action), 403);
    }

    private function findRecord(Request $request, string $module, int $id, bool $lock = false): BusinessRecord
    {
        return BusinessRecord::query()->visibleTo($request->user())->where('module', $module)->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($id);
    }

    private function form(Request $request, string $module, BusinessRecord $record): View
    {
        $user = $request->user();

        return view('workspace.form', [
            'title' => ($record->exists ? 'Edit ' : 'Create ').ModuleCatalog::label($module),
            'module' => $module, 'record' => $record, 'document' => ModuleCatalog::isDocument($module),
            'groups' => ($user->isAdministrator() ? UserGroup::query() : $user->groups())->orderBy('name')->get(),
            'parties' => BusinessRecord::query()->visibleTo($user)->where('module', 'parties')->orderBy('name')->get(),
            'items' => BusinessRecord::query()->visibleTo($user)->where('module', 'items')->with('itemProfile')->orderBy('name')->get(),
        ]);
    }

    private function saveRecord(Request $request, string $module, ?int $id = null): void
    {
        $document = ModuleCatalog::isDocument($module);
        if ($module === 'party-groups') {
            $request->merge(['contacts' => $request->input('contacts', [])]);
        }
        $rules = [
            'name' => ['required', 'string', 'max:180'],
            'reference' => ['nullable', 'string', 'max:100'],
            'record_date' => ['required', 'date'],
            'status' => ['required', Rule::in(['draft', 'posted'])],
            'user_group_id' => ['nullable', 'integer', Rule::exists('user_groups', 'id')],
            'party_id' => [$document ? 'required' : 'nullable', 'integer'],
            'item_id' => [isset(ModuleCatalog::stockDirections()[$module]) ? 'required' : 'nullable', 'integer'],
            'quantity' => [$document ? 'required' : 'nullable', 'integer', 'min:1', 'max:1000000'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'],
            'tax' => ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'stock_units' => ['nullable', 'array', 'max:500'],
            'stock_units.*' => ['array:item_type,serial_number,rto_serial_number'],
            'stock_units.*.item_type' => ['required', 'string'],
            'stock_units.*.serial_number' => ['required', 'string', 'max:100'],
            'stock_units.*.rto_serial_number' => ['nullable', 'string', 'max:100'],
            'stock_unit_ids' => ['nullable', 'array', 'max:500'],
            'stock_unit_ids.*' => ['integer', 'distinct'],
        ];
        if ($module === 'party-groups') {
            $rules += [
                'contacts' => ['present', 'array', 'list'],
                'contacts.*' => ['required', 'array:role,name,phone'],
                'contacts.*.role' => ['required', 'string', 'max:180'],
                'contacts.*.name' => ['required', 'string', 'max:180'],
                'contacts.*.phone' => ['required', 'string', 'regex:/^[+0-9()\s-]{7,20}$/'],
            ];
        }
        $data = $request->validate($rules);
        DB::transaction(function () use ($request, $module, $id, $data): void {
            $entry = $id ? $this->findRecord($request, $module, $id, true) : new BusinessRecord;
            if ($entry->exists && $entry->salesReturn()->exists()) {
                throw ValidationException::withMessages(['record' => 'Credit notes linked to posted sales returns are retained with their original amount.']);
            }
            if ($entry->exists && (InvoiceLine::query()->where('business_record_id', $entry->id)->exists() || InvoicePayment::query()->where('business_record_id', $entry->id)->exists())) {
                throw ValidationException::withMessages(['record' => 'Posted invoices and payment allocations cannot be edited.']);
            }
            if ($entry->exists && $entry->stockMovements()->exists()) {
                throw ValidationException::withMessages(['record' => 'Posted serial stock entries cannot be edited. Use a return entry for stock corrections.']);
            }
            $before = $entry->exists ? $entry->toArray() : null;
            $groupId = empty($data['user_group_id']) ? null : (int) $data['user_group_id'];
            if ($entry->exists && $entry->user_group_id !== $groupId && ! $request->user()->isAdministrator() && $entry->created_by !== $request->user()->id) {
                abort(403, 'Only the creator or an administrator can change sharing.');
            }
            if ($entry->exists && $entry->user_group_id !== $groupId && BusinessRecord::query()->where(fn (Builder $query) => $query->where('item_id', $entry->id)->orWhere('party_id', $entry->id))->exists()) {
                throw ValidationException::withMessages(['user_group_id' => 'Sharing cannot change while this record is used by transactions.']);
            }
            if ($groupId && ! $request->user()->isAdministrator()) {
                abort_unless($request->user()->groups()->whereKey($groupId)->exists(), 403);
            }
            foreach (['party_id' => 'parties', 'item_id' => 'items'] as $field => $relatedModule) {
                if (! empty($data[$field])) {
                    $related = BusinessRecord::query()->visibleTo($request->user())->where('module', $relatedModule)->find((int) $data[$field]);
                    $ownerId = $entry->exists ? $entry->created_by : $request->user()->id;
                    if (! $related || $related->user_group_id !== $groupId || (! $groupId && $related->created_by !== $ownerId)) {
                        throw ValidationException::withMessages([$field => 'Select an accessible record with the same sharing group.']);
                    }
                }
            }
            $oldItem = $entry->item_id;
            $itemId = empty($data['item_id']) ? null : (int) $data['item_id'];
            $itemIds = array_unique(array_filter([$oldItem, $itemId]));
            sort($itemIds);
            foreach ($itemIds as $stockItemId) {
                $this->lockStockItem($stockItemId);
            }
            $quantity = (int) ($data['quantity'] ?? 1);
            $rate = (int) round(((float) ($data['rate'] ?? 0)) * 100);
            $tax = (int) round(((float) ($data['tax'] ?? 0)) * 100);
            $subtotal = $quantity * $rate;
            $entry->forceFill([
                'module' => $module, 'name' => $data['name'], 'reference' => $data['reference'] ?? null,
                'record_date' => $data['record_date'], 'status' => $data['status'], 'notes' => $data['notes'] ?? null,
                'created_by' => $entry->exists ? $entry->created_by : $request->user()->id,
                'updated_by' => $request->user()->id, 'user_group_id' => $groupId,
                'party_id' => $data['party_id'] ?? null, 'item_id' => $itemId,
                'quantity' => $quantity, 'rate_paise' => $rate, 'tax_basis_points' => $tax,
                'total_paise' => $subtotal + (int) round($subtotal * $tax / 10000),
            ]);
            if ($module === 'party-groups') {
                $entry->contacts = $data['contacts'];
            }
            $entry->save();
            if ($itemId && isset(ModuleCatalog::stockDirections()[$module])) {
                $profile = Item::query()->where('business_record_id', $itemId)->first();
                if ($profile) {
                    app(RecordStockMovement::class)->execute($entry, $profile, $data['stock_units'] ?? [], $data['stock_unit_ids'] ?? []);
                }
            }
            foreach ($itemIds as $stockItemId) {
                $this->validateStock($stockItemId);
            }
            Activity::record($request->user(), $id ? 'Updated' : 'Created', $entry, $before, $entry->toArray());
        }, 3);
    }

    private function lockStockItem(?int $itemId): void
    {
        if ($itemId) {
            BusinessRecord::query()->whereKey($itemId)->lockForUpdate()->firstOrFail();
        }
    }

    private function validateStock(?int $itemId): void
    {
        if (! $itemId) {
            return;
        }
        $balance = BusinessRecord::query()->where('item_id', $itemId)->where('status', 'posted')
            ->whereIn('module', array_keys(ModuleCatalog::stockDirections()))->lockForUpdate()->get()
            ->sum(fn (BusinessRecord $record): int => $record->quantity * ModuleCatalog::stockDirections()[$record->module]);
        if ($balance < 0) {
            throw ValidationException::withMessages(['quantity' => 'Insufficient stock. This change would make the item stock negative.']);
        }
    }

    /** @return list<string> */
    private function reportSources(string $module): array
    {
        return match ($module) {
            'current-stocks', 'stocks-history', 'party-stocks-check' => array_keys(ModuleCatalog::stockDirections()),
            'sale-report', 'gst-1-sales', 'sales-target-report' => ['sales-invoice', 'sales-return'],
            'purchase-report', 'gst-2-purchase' => ['purchase', 'smart-purchase', 'purchase-return'],
            'all-parties' => ['parties'],
            'return-trace-report' => ['sales-return', 'purchase-return', 'replacement'],
            'bank-report' => ['bank-transactions'],
            default => array_keys(array_merge(ModuleCatalog::menus()['Purchase'], ModuleCatalog::menus()['Sales'])),
        };
    }

    private function reportNotice(string $module): ?string
    {
        return match ($module) {
            'profit-loss', 'party-profit-loss', 'bill-wise-profit' => 'Transaction register shown below. Audited profit requires item cost valuation and expense allocation; a profit figure is not calculated here.',
            'balance-sheet' => 'Transaction register shown below. A balance sheet requires opening balances and a double-entry ledger, which are not configured yet.',
            'ageing-report' => 'Transaction register shown below. Ageing buckets require invoice due dates and payment allocation, which are not configured yet.',
            'sales-target-report' => 'Actual sales shown below. Target comparison requires sales targets to be configured.',
            'gst-1-sales', 'gst-2-purchase', 'gst-3-summary' => 'Internal tax register. Statutory GST return generation requires GSTIN, HSN and place-of-supply configuration.',
            'replacement' => 'Record replacements here. Use a sales return and a new sales invoice to record the physical stock movements.',
            default => null,
        };
    }
}
