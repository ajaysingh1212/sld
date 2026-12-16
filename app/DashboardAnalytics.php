<?php

namespace App;

use App\Enums\ItemType;
use App\Models\Activation;
use App\Models\BusinessRecord;
use App\Models\InvoiceLine;
use App\Models\Party;
use App\Models\StockUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardAnalytics
{
    public const METRICS = [
        'activations' => ['Total activations', 'All activation requests', false, 'violet'],
        'active' => ['Active activations', 'Approved activation records', false, 'emerald'],
        'pending' => ['Pending approvals', 'Requests awaiting review', false, 'amber'],
        'expired' => ['Expired activations', 'Approved records past expiry', false, 'rose'],
        'sales' => ['Total sales', 'Posted sales invoice lines', true, 'violet'],
        'purchases' => ['Total purchase', 'Posted purchase entries', true, 'blue'],
        'parties' => ['Active parties', 'Parties visible to your account', false, 'emerald'],
        'items' => ['Device catalog', 'Items visible to your account', false, 'blue'],
        'drafts' => ['Draft entries', 'Stock entries waiting to be posted', false, 'amber'],
        'returns' => ['Total returns', 'Posted sales and purchase returns', true, 'rose'],
    ];

    /** @return array<string, mixed> */
    public function filters(Request $request): array
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(['all', 'today', 'this_week', 'last_week', 'this_month', 'last_month', 'this_year', 'custom'])],
            'from' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d'],
            'to' => ['required_if:period,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'party_id' => ['nullable', 'integer', 'min:1'],
            'party_group_id' => ['nullable', 'integer', 'min:1'],
            'item_id' => ['nullable', 'integer', 'min:1'],
            'item_type' => ['nullable', Rule::in(array_keys(ItemType::options()))],
            'status' => ['nullable', Rule::in(['pending', 'active', 'rejected', 'replaced', 'draft', 'posted'])],
            'search' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'metric' => ['nullable', Rule::in(array_keys(self::METRICS))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $filters['period'] ??= 'all';
        $today = CarbonImmutable::today();
        [$from, $to] = match ($filters['period']) {
            'today' => [$today, $today],
            'this_week' => [$today->startOfWeek(), $today->endOfWeek()],
            'last_week' => [$today->subWeek()->startOfWeek(), $today->subWeek()->endOfWeek()],
            'this_month' => [$today->startOfMonth(), $today->endOfMonth()],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$today->startOfYear(), $today->endOfYear()],
            'custom' => [CarbonImmutable::parse($filters['from']), CarbonImmutable::parse($filters['to'])],
            default => [null, null],
        };
        $filters['from'] = $from?->toDateString();
        $filters['to'] = $to?->toDateString();

        return $filters;
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed> */
    public function data(User $user, array $filters): array
    {
        $cards = [];
        foreach (self::METRICS as $key => [$label, $caption, $money, $tone]) {
            $query = $this->query($user, $key, $filters);
            $cards[] = compact('key', 'label', 'caption', 'money', 'tone') + ['value' => $money ? (int) $query->sum('total_paise') / 100 : $query->count()];
        }
        $metric = $filters['metric'] ?? 'activations';
        $activation = in_array($metric, ['activations', 'active', 'pending', 'expired'], true);
        $money = self::METRICS[$metric][2];
        $date = $activation ? 'activation_date' : 'record_date';
        $query = $this->query($user, $metric, $filters);
        $aggregate = $money ? 'SUM(total_paise) / 100.0' : 'COUNT(*)';
        $range = $money ? 'MIN(total_paise) / 100.0 as low, MAX(total_paise) / 100.0 as high' : '0 as low, COUNT(*) as high';
        $daily = (clone $query)->selectRaw("$date as date, $aggregate as value, $range, MIN(id) as first_id, MAX(id) as last_id")->groupBy($date)->orderBy($date)->get();
        $endValues = $money ? (clone $query)->whereIn('id', $daily->pluck('first_id')->merge($daily->pluck('last_id')))->pluck('total_paise', 'id') : collect();
        $start = CarbonImmutable::parse($filters['from'] ?? $daily->first()?->getAttribute('date') ?? today());
        $end = CarbonImmutable::parse($filters['to'] ?? $daily->last()?->getAttribute('date') ?? today());
        $monthly = $start->diffInDays($end) > 62;
        $series = $daily->groupBy(fn ($row): string => substr((string) $row->getAttribute('date'), 0, $monthly ? 7 : 10))
            ->map(fn ($rows, string $date): array => [
                'date' => $date, 'label' => CarbonImmutable::parse($date)->format($monthly ? 'M Y' : 'd M'), 'value' => (float) $rows->sum('value'),
                'open' => $money ? (float) $endValues->get($rows->first()->getAttribute('first_id')) / 100 : 0,
                'close' => $money ? (float) $endValues->get($rows->last()->getAttribute('last_id')) / 100 : (float) $rows->sum('value'),
                'low' => (float) $rows->min('low'), 'high' => $money ? (float) $rows->max('high') : (float) $rows->sum('value'),
            ]);
        if ($daily->isNotEmpty()) {
            $filled = collect();
            for ($cursor = $monthly ? $start->startOfMonth() : $start; $cursor <= $end; $cursor = $monthly ? $cursor->addMonth() : $cursor->addDay()) {
                $key = $cursor->format($monthly ? 'Y-m' : 'Y-m-d');
                $filled->push($series->get($key, ['date' => $key, 'label' => $cursor->format($monthly ? 'M Y' : 'd M'), 'value' => 0, 'open' => 0, 'close' => 0, 'low' => 0, 'high' => 0]));
            }
            $series = $filled;
        }
        $distribution = (clone $query)->selectRaw("status, $aggregate as value")->groupBy('status')->get()
            ->map(fn ($row): array => ['label' => ucfirst($row->status), 'value' => (float) $row->getAttribute('value')])->values();
        $records = (clone $query)->with($activation ? ['party', 'stockUnit.item'] : ['party', 'item', 'creator', 'group'])->orderByDesc($date)->orderByDesc('id')->paginate(12);
        $rows = $records->getCollection()->map(fn ($row): array => [
            'name' => $activation ? $row->number : $row->name,
            'reference' => $activation ? $row->vehicle_registration : $row->reference,
            'date' => $row->{$date}->format('d M Y'), 'party' => $row->party?->name,
            'item' => $activation ? $row->stockUnit?->item?->name : $row->item?->name,
            'status' => ucfirst($row->status), 'value' => $money ? $row->total_paise / 100 : 1,
            'url' => $activation ? route('activations.show', $row->id) : route('workspace.show', [$row->module, $row->id]),
        ])->values();

        $recent = $this->query($user, 'recent', $filters)->with(['creator', 'group'])->latest()->limit(7)->get()->map(fn (BusinessRecord $record): array => [
            'name' => $record->name, 'reference' => $record->reference ?? '#'.str_pad((string) $record->id, 5, '0', STR_PAD_LEFT),
            'module' => ModuleCatalog::label($record->module), 'date' => $record->record_date->format('d M Y'),
            'creator' => $record->creator?->name ?? 'Unavailable user', 'group' => $record->group?->name ?? 'Private',
            'status' => ucfirst($record->status), 'amount' => $record->total_paise / 100,
            'url' => route('workspace.show', [$record->module, $record->id]),
        ]);

        return ['cards' => $cards, 'metric' => $metric, 'money' => $money, 'series' => $series->values(), 'distribution' => $distribution, 'recent' => $recent,
            'rows' => $rows, 'total' => $records->total(), 'page' => $records->currentPage(), 'lastPage' => $records->lastPage(), 'filters' => $filters,
            'interval' => $monthly ? 'Monthly' : 'Daily'];
    }

    /** @return array<string, mixed> */
    public function options(User $user): array
    {
        $visible = BusinessRecord::query()->visibleTo($user);
        $parties = Party::query()->where(function (Builder $query) use ($user): void {
            $query->whereHas('record', fn (Builder $query) => $query->visibleTo($user)->when(! $user->hasModulePermission('parties', 'view'), fn (Builder $query) => $query->whereRaw('1 = 0')))
                ->orWhere('user_id', $user->id);
        })->orderBy('name')->get(['business_record_id as id', 'name', 'party_group_id']);

        return ['parties' => $parties,
            'groups' => (clone $visible)->where('module', 'party-groups')->when(! $user->hasModulePermission('party-groups', 'view'), fn (Builder $query) => $query->whereRaw('1 = 0'))->orderBy('name')->get(['id', 'name']),
            'items' => BusinessRecord::query()->inventoryItemsFor($user)->when(! $user->hasModulePermission('items', 'view') && ! $user->canRequestActivation(), fn (Builder $query) => $query->whereRaw('1 = 0'))->orderBy('name')->get(['id', 'name']),
            'types' => ItemType::options()];
    }

    /** @param array<string, mixed> $filters */
    private function query(User $user, string $metric, array $filters): Builder
    {
        $activation = in_array($metric, ['activations', 'active', 'pending', 'expired'], true);
        if ($activation) {
            $query = Activation::query()->visibleTo($user);
            $query->when(! $user->can('viewAny', Activation::class), fn (Builder $query) => $query->whereRaw('1 = 0'));
            if ($metric !== 'activations') {
                $query->where('status', $metric === 'pending' ? 'pending' : 'active');
            }
            if ($metric === 'expired') {
                $query->whereDate('expires_on', '<', today());
            }
            $query->when($filters['item_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('stockUnit', fn (Builder $query) => $query->where('item_id', $id)));
            $query->when($filters['item_type'] ?? null, fn (Builder $query, string $type) => $query->whereHas('stockUnit', fn (Builder $query) => $query->where('item_type', $type)));
            $query->when($filters['district'] ?? null, fn (Builder $query, string $district) => $query->where('district', $district));
        } else {
            $allowed = array_keys(array_filter(ModuleCatalog::all(), fn (string $label, string $module): bool => $user->hasModulePermission($module, 'view'), ARRAY_FILTER_USE_BOTH));
            $query = BusinessRecord::query()->visibleTo($user)->whereIn('module', $allowed);
            $modules = match ($metric) {
                'sales' => ['sales-invoice'], 'purchases' => ['purchase', 'smart-purchase'],
                'returns' => ['sales-return', 'purchase-return'], 'parties' => ['parties'], 'items' => ['items'],
                'recent' => $allowed,
                default => array_keys(ModuleCatalog::stockDirections()),
            };
            $query->whereIn('module', $modules);
            if (in_array($metric, ['sales', 'purchases', 'returns', 'drafts'], true)) {
                $query->where('status', $metric === 'drafts' ? 'draft' : 'posted');
            }
            $query->when($filters['item_id'] ?? null, fn (Builder $query, int $id) => $query->where($metric === 'items' ? 'id' : 'item_id', $id));
            $query->when($filters['item_type'] ?? null, function (Builder $query, string $type) use ($metric): void {
                $units = StockUnit::query()->where('item_type', $type)->select($metric === 'items' ? 'item_id' : 'source_record_id');
                $query->where(function (Builder $query) use ($units, $type): void {
                    $query->whereIn('id', $units)->orWhereIn('id', InvoiceLine::query()->where('item_type', $type)->select('business_record_id'))
                        ->orWhereHas('stockMovements.unit', fn (Builder $query) => $query->where('item_type', $type));
                });
            });
            $query->when($filters['district'] ?? null, fn (Builder $query, string $district) => $query->whereIn($metric === 'parties' ? 'id' : 'party_id', Party::query()->where('district', $district)->select('business_record_id')));
        }
        $partyColumn = ! $activation && $metric === 'parties' ? 'id' : 'party_id';
        $query->when($filters['party_id'] ?? null, fn (Builder $query, int $id) => $query->where($partyColumn, $id));
        $query->when($filters['party_group_id'] ?? null, fn (Builder $query, int $id) => $query->whereIn($partyColumn, Party::query()->where('party_group_id', $id)->select('business_record_id')));
        $date = $activation ? 'activation_date' : 'record_date';
        $query->when($filters['from'] ?? null, fn (Builder $query, string $dateValue) => $query->whereDate($date, '>=', $dateValue));
        $query->when($filters['to'] ?? null, fn (Builder $query, string $dateValue) => $query->whereDate($date, '<=', $dateValue));
        $query->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status));
        $query->when($filters['search'] ?? null, function (Builder $query, string $search) use ($activation): void {
            $query->where(function (Builder $query) use ($search, $activation): void {
                foreach ($activation ? ['number', 'customer_name', 'vehicle_registration', 'customer_phone'] : ['name', 'reference'] as $column) {
                    $query->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        });

        return $query;
    }
}
