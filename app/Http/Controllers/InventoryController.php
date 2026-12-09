<?php

namespace App\Http\Controllers;

use App\DataTable;
use App\Enums\ItemType;
use App\Models\BusinessRecord;
use App\Models\Party;
use App\Models\StockUnit;
use App\ModuleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function current(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('current-stocks', 'view'), 403);
        $data = $this->validateFilters($request);
        $serialMode = ($data['mode'] ?? '') === 'serials';
        $filters = DataTable::filters($request, $serialMode ? ['serial_number', 'received_on', 'cost_paise'] : ['name', 'in', 'out', 'balance', 'valuation'], $serialMode ? 'serial_number' : 'name');
        $units = $this->unitQuery($request)->where('status', 'in_stock');
        $serials = null;
        $stockRows = null;
        if ($serialMode) {
            $serials = (clone $units)->with('item.itemProfile')->orderBy($filters['sort'], $filters['direction'])->orderBy('id')->paginate($filters['per_page'])->withQueryString();
            $quantity = (clone $units)->count();
            $valuation = (clone $units)->sum('cost_paise');
        } else {
            $serialized = (clone $units)->selectRaw('item_id, item_type, COUNT(*) as balance, SUM(cost_paise) as valuation')->groupBy('item_id', 'item_type')->with('item.itemProfile')->get()
                ->map(fn (StockUnit $row): array => ['item_id' => $row->item_id, 'name' => $row->item->name, 'code' => $row->item->itemProfile?->code,
                    'item_type' => $row->item_type->value, 'type_label' => $row->item_type->label(), 'in' => (int) $row->getAttribute('balance'), 'out' => 0, 'balance' => (int) $row->getAttribute('balance'), 'valuation' => (int) $row->getAttribute('valuation'), 'tracked' => true]);
            $legacy = collect();
            if (! $request->filled('holder_party_id') && ! Party::query()->where('user_id', $request->user()->id)->exists() && ! $request->filled('item_type') && ! $request->filled('serial_from') && ! $request->filled('serial_to') && ! $request->filled('from') && ! $request->filled('to')) {
                $incoming = array_keys(array_filter(ModuleCatalog::stockDirections(), fn (int $direction): bool => $direction > 0));
                $legacyQuery = BusinessRecord::query()->visibleTo($request->user())->where('status', 'posted')->whereIn('module', array_keys(ModuleCatalog::stockDirections()))->whereDoesntHave('stockMovements')
                    ->whereHas('item', fn (Builder $items) => $items->visibleTo($request->user())->whereHas('itemProfile', fn (Builder $profiles) => $profiles->where('serial_tracking', false)))
                    ->when($data['item_id'] ?? null, fn (Builder $query, string $id) => $query->where('item_id', $id));
                if ($filters['search'] !== '') {
                    $legacyQuery->whereHas('item', fn (Builder $items) => $items->where(fn (Builder $items) => $items->where('name', 'like', '%'.$filters['search'].'%')->orWhere('reference', 'like', '%'.$filters['search'].'%')));
                }
                $placeholders = implode(',', array_fill(0, count($incoming), '?'));
                $legacy = $legacyQuery->select('item_id')->selectRaw('SUM(CASE WHEN module IN ('.$placeholders.') THEN quantity ELSE 0 END) as stock_in, SUM(CASE WHEN module IN ('.$placeholders.') THEN 0 ELSE quantity END) as stock_out', [...$incoming, ...$incoming])
                    ->groupBy('item_id')->with('item.itemProfile')->get()->map(function (BusinessRecord $row): array {
                        $balance = (int) $row->getAttribute('stock_in') - (int) $row->getAttribute('stock_out');

                        return ['item_id' => $row->item_id, 'name' => $row->item->name, 'code' => $row->item->itemProfile?->code, 'item_type' => null, 'type_label' => 'Legacy · type unavailable',
                            'in' => (int) $row->getAttribute('stock_in'), 'out' => (int) $row->getAttribute('stock_out'), 'balance' => $balance,
                            'valuation' => $balance * $row->item->itemProfile->purchase_total_paise, 'tracked' => false];
                    });
            }
            $rows = $serialized->concat($legacy)->filter(function (array $row) use ($data): bool {
                return (! isset($data['min_value']) || $row['valuation'] >= (float) $data['min_value'] * 100)
                    && (! isset($data['max_value']) || $row['valuation'] <= (float) $data['max_value'] * 100);
            })->sortBy($filters['sort'], SORT_NATURAL | SORT_FLAG_CASE, $filters['direction'] === 'desc')->values();
            $quantity = $rows->sum('balance');
            $valuation = $rows->sum('valuation');
            $stockRows = new LengthAwarePaginator($rows->forPage($filters['page'], $filters['per_page'])->values(), $rows->count(), $filters['per_page'], $filters['page'], ['path' => $request->url(), 'query' => $request->query()]);
        }

        return view('inventory.current', $this->viewData($request, 'current-stocks', $filters) + compact('stockRows', 'serials', 'serialMode', 'quantity', 'valuation'));
    }

    public function history(Request $request): View
    {
        abort_unless($request->user()->hasModulePermission('stocks-history', 'view'), 403);
        $data = $this->validateFilters($request);
        $filters = DataTable::filters($request, ['record_date', 'name', 'quantity', 'created_at'], 'record_date', 'desc');
        $selfParty = Party::query()->where('user_id', $request->user()->id)->first();
        $holder = $request->filled('holder_party_id') ? $request->integer('holder_party_id') : $selfParty?->business_record_id;
        StockUnit::query()->heldBy($request->user(), $holder);
        $query = BusinessRecord::query()->where('status', 'posted')->whereIn('module', array_keys(ModuleCatalog::stockDirections()));
        if ($holder !== null) {
            $query->whereHas('stockMovements', fn (Builder $movements) => $movements->where('holder_party_id', $holder));
        } else {
            $query->visibleTo($request->user())->whereHas('item', fn (Builder $items) => $items->visibleTo($request->user()))->where(fn (Builder $records) => $records->whereDoesntHave('stockMovements')->orWhereHas('stockMovements', fn (Builder $movements) => $movements->whereNull('holder_party_id')));
        }
        $query
            ->when($data['item_id'] ?? null, fn (Builder $query, string $id) => $query->where('item_id', $id))
            ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('record_date', '>=', $date))
            ->when($data['to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('record_date', '<=', $date));
        $query->when($data['movement'] ?? null, fn (Builder $query, string $direction) => $query->whereIn('module', array_keys(array_filter(ModuleCatalog::stockDirections(), fn (int $value): bool => $value === ($direction === 'in' ? 1 : -1)))));
        if ($filters['search'] !== '') {
            $search = '%'.$filters['search'].'%';
            $query->where(fn (Builder $query) => $query->where('name', 'like', $search)->orWhere('reference', 'like', $search)->orWhereHas('item', fn (Builder $items) => $items->where('name', 'like', $search))->orWhereHas('stockMovements.unit', fn (Builder $units) => $units->where('serial_number', 'like', $search)->orWhere('rto_serial_number', 'like', $search)));
        }
        if ($request->filled('item_type') || $request->filled('serial_from') || $request->filled('serial_to')) {
            $query->whereHas('stockMovements.unit', fn (Builder $units) => $this->filterSerials($units, $request));
        }
        $records = $query->with(['item.itemProfile', 'creator', 'stockMovements' => fn ($movements) => $movements->where('holder_party_id', $holder)->whereHas('unit', fn (Builder $units) => $this->filterSerials($units, $request))->with('unit')])
            ->orderBy($filters['sort'], $filters['direction'])->orderByDesc('id')->paginate($filters['per_page'])->withQueryString();

        return view('inventory.history', $this->viewData($request, 'stocks-history', $filters) + compact('records'));
    }

    /** @return array<string, mixed> */
    private function validateFilters(Request $request): array
    {
        return $request->validate([
            'mode' => ['nullable', Rule::in(['summary', 'serials'])], 'item_id' => ['nullable', 'integer'],
            'holder_party_id' => ['nullable', 'integer'],
            'item_type' => ['nullable', Rule::enum(ItemType::class)], 'movement' => ['nullable', Rule::in(['in', 'out'])],
            'serial_from' => ['nullable', 'string', 'max:100'], 'serial_to' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'],
            'min_value' => ['nullable', 'numeric', 'min:0', 'max:100000000000'],
            'max_value' => ['nullable', 'numeric', 'min:0', 'max:100000000000', Rule::when($request->filled('min_value'), ['gte:min_value'])],
        ]);
    }

    /** @return Builder<StockUnit> */
    private function unitQuery(Request $request): Builder
    {
        $query = StockUnit::query()->heldBy($request->user(), $request->filled('holder_party_id') ? $request->integer('holder_party_id') : null);
        $this->filterSerials($query, $request);
        $query->when($request->input('item_id'), fn (Builder $query, string $id) => $query->where('item_id', $id));
        $query->when($request->input('from'), fn (Builder $query, string $date) => $query->whereDate('received_on', '>=', $date));
        $query->when($request->input('to'), fn (Builder $query, string $date) => $query->whereDate('received_on', '<=', $date));
        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn (Builder $query) => $query->where('serial_number', 'like', $search)->orWhere('rto_serial_number', 'like', $search)->orWhereHas('item', fn (Builder $items) => $items->where('name', 'like', $search)->orWhere('reference', 'like', $search)));
        }
        if ($request->input('mode') === 'serials') {
            $query->when($request->input('min_value'), fn (Builder $query, string $value) => $query->where('cost_paise', '>=', (int) round((float) $value * 100)));
            $query->when($request->input('max_value') !== null && $request->input('max_value') !== '', fn (Builder $query) => $query->where('cost_paise', '<=', (int) round((float) $request->input('max_value') * 100)));
        }

        return $query;
    }

    /** @param Builder<StockUnit> $query */
    private function filterSerials(Builder $query, Request $request): void
    {
        $query->when($request->input('item_type'), fn (Builder $query, string $type) => $query->where('item_type', $type));
        $query->when($request->input('serial_from'), fn (Builder $query, string $serial) => $query->where('serial_number', '>=', strtoupper($serial)));
        $query->when($request->input('serial_to'), fn (Builder $query, string $serial) => $query->where('serial_number', '<=', strtoupper($serial)));
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function viewData(Request $request, string $module, array $filters): array
    {
        return ['title' => $module === 'current-stocks' ? 'Current stocks' : 'Stock history', 'module' => $module, 'filters' => $filters, 'types' => ItemType::options(), 'holderName' => $request->filled('holder_party_id') ? BusinessRecord::query()->whereKey($request->integer('holder_party_id'))->value('name') : null,
            'items' => BusinessRecord::query()->inventoryItemsFor($request->user())->with('itemProfile')->orderBy('name')->get()];
    }
}
