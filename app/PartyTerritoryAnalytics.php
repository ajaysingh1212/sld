<?php

namespace App;

use App\Models\Activation;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Party;
use App\Models\StockUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PartyTerritoryAnalytics
{
    public const METRICS = [
        'stocks' => ['Total stock', 'Currently held units · receipt-date filter', false, 'blue'],
        'activations' => ['Total activations', 'Activation requests · activation-date filter', false, 'violet'],
        'sales' => ['Total sales', 'Posted invoices billed to selected parties', true, 'emerald'],
        'payments' => ['Payment in', 'Receipts allocated to sales invoices', true, 'amber'],
        'dues' => ['Total dues', 'Opening balance + current invoice balance', true, 'rose'],
    ];

    /** @return array<string, mixed> */
    public function filters(Request $request, DashboardAnalytics $analytics): array
    {
        return $analytics->filters($request) + $request->validate([
            'rto' => ['required', Rule::in(array_column(BiharTerritories::map()['districts'], 'code'))],
            'territory_metric' => ['nullable', Rule::in(array_keys(self::METRICS))],
            'stock_status' => ['nullable', Rule::in(['in_stock', 'activated', 'sold', 'returned', 'replaced', 'all'])],
            'activation_status' => ['nullable', Rule::in(['active', 'pending', 'rejected', 'replaced'])],
            'payment_status' => ['nullable', Rule::in(['due', 'settled', 'credit'])],
            'serial' => ['nullable', 'string', 'max:100'],
            'party_search' => ['nullable', 'string', 'max:100'],
            'party_page' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /** @param array<string, mixed> $filters
     * @return array{counts: array<string, int>, total: int, unmapped: int} */
    public function map(User $user, array $filters): array
    {
        $counts = array_fill_keys(array_column(BiharTerritories::map()['districts'], 'code'), 0);
        $groups = $this->parties($user, $filters)->selectRaw('party_group_id, COUNT(*) as party_count')->groupBy('party_group_id')->with('partyGroup')->get();
        $unmapped = 0;
        foreach ($groups as $group) {
            $code = BiharTerritories::code($group->partyGroup?->name, $group->partyGroup?->reference);
            $count = (int) $group->getAttribute('party_count');
            if (isset($counts[$code])) {
                $counts[$code] += $count;
            } else {
                $unmapped += $count;
            }
        }

        return ['counts' => $counts, 'total' => array_sum($counts), 'unmapped' => $unmapped];
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed> */
    public function data(User $user, array $filters): array
    {
        $groupIds = BusinessRecord::query()->where('module', 'party-groups')->get(['id', 'name', 'reference'])
            ->filter(fn (BusinessRecord $group): bool => BiharTerritories::code($group->name, $group->reference) === $filters['rto'])->pluck('id');
        $parties = $this->parties($user, $filters)->whereIn('party_group_id', $groupIds);
        $partyIds = (clone $parties)->select('business_record_id');
        $partyNames = (clone $parties)->pluck('name', 'business_record_id');
        $cards = [];
        $totalsByParty = [];
        $sources = [];
        foreach (self::METRICS as $key => [$label, $caption, $money, $tone]) {
            [$query, $date, $amount, $partyColumn, $allowed] = $this->source($user, $key, $filters, $partyIds);
            $sources[$key] = [$query, $date, $amount];
            $totals = (clone $query)->selectRaw("$partyColumn as party_key, SUM($amount) as total_value")->groupByRaw($partyColumn)->pluck('total_value', 'party_key');
            if ($key === 'payments' && $totals->isNotEmpty()) {
                $invoiceParties = Invoice::query()->whereIn('id', $totals->keys())->pluck('party_id', 'id');
                $byParty = [];
                foreach ($totals as $invoiceId => $value) {
                    $partyId = $invoiceParties->get($invoiceId);
                    $byParty[$partyId] = ($byParty[$partyId] ?? 0) + (int) $value;
                }
                $totals = collect($byParty);
            }
            $totalsByParty[$key] = $totals;
            $cards[] = compact('key', 'label', 'caption', 'money', 'tone', 'allowed') + ['value' => $allowed ? (float) $totals->sum() / ($money ? 100 : 1) : null];
        }
        $metric = $filters['territory_metric'] ?? 'stocks';
        $filters['metric'] = $metric;
        [$query, $date, $amount] = $sources[$metric];
        $money = self::METRICS[$metric][2];
        $divisor = $money ? 100 : 1;
        $daily = (clone $query)->selectRaw("$date as date, SUM($amount) as total_value, MIN($amount) as low_value, MAX($amount) as high_value, MIN(id) as first_id, MAX(id) as last_id")->groupBy($date)->orderBy($date)->get();
        $ends = (clone $query)->whereIn('id', $daily->pluck('first_id')->merge($daily->pluck('last_id')))->selectRaw("id, $amount as amount_value")->pluck('amount_value', 'id');
        $start = CarbonImmutable::parse($filters['from'] ?? $daily->first()?->getAttribute('date') ?? today());
        $end = CarbonImmutable::parse($filters['to'] ?? $daily->last()?->getAttribute('date') ?? today());
        $monthly = $start->diffInDays($end) > 62;
        $buckets = $daily->groupBy(fn ($row): string => substr((string) $row->getAttribute('date'), 0, $monthly ? 7 : 10))->map(fn ($rows): array => [
            'value' => (float) $rows->sum('total_value') / $divisor,
            'open' => $money ? (float) $ends->get($rows->first()->getAttribute('first_id')) / $divisor : 0,
            'close' => $money ? (float) $ends->get($rows->last()->getAttribute('last_id')) / $divisor : (float) $rows->sum('total_value'),
            'low' => $money ? (float) $rows->min('low_value') / $divisor : 0,
            'high' => $money ? (float) $rows->max('high_value') / $divisor : (float) $rows->sum('total_value'),
        ]);
        $series = [];
        if ($daily->isNotEmpty()) {
            for ($cursor = $monthly ? $start->startOfMonth() : $start; $cursor <= $end; $cursor = $monthly ? $cursor->addMonth() : $cursor->addDay()) {
                $key = $cursor->format($monthly ? 'Y-m' : 'Y-m-d');
                $series[] = ['date' => $key, 'label' => $cursor->format($monthly ? 'M Y' : 'd M')] + $buckets->get($key, ['value' => 0, 'open' => 0, 'close' => 0, 'low' => 0, 'high' => 0]);
            }
        }
        $distributionColumn = $metric === 'stocks' ? 'item_type' : 'status';
        $distribution = $metric === 'payments'
            ? collect([['label' => 'Payment in', 'value' => (float) (clone $query)->sum('amount_paise') / 100]])
            : (clone $query)->selectRaw("$distributionColumn as category, SUM($amount) as total_value")->groupBy($distributionColumn)->get()->map(fn ($row): array => ['label' => ucfirst((string) $row->getRawOriginal('category')), 'value' => (float) $row->getAttribute('total_value') / $divisor]);
        if ($metric === 'dues') {
            $category = "CASE WHEN $amount > 0 THEN 'Outstanding' WHEN $amount < 0 THEN 'Credit (absolute)' ELSE 'Settled' END";
            $distribution = (clone $query)->selectRaw("$category as category, SUM(ABS($amount)) as total_value")->groupByRaw($category)->get()
                ->map(fn ($row): array => ['label' => $row->getAttribute('category'), 'value' => (float) $row->getAttribute('total_value') / 100]);
        }
        $relations = match ($metric) {
            'stocks' => ['item', 'activationClaim'], 'activations' => ['party', 'stockUnit.item'], 'payments' => ['invoice.party'], default => ['party'],
        };
        $records = (clone $query)->with($relations)->orderByDesc($date)->orderByDesc('id')->paginate(12);
        $rows = $records->getCollection()->map(function ($row) use ($metric, $date, $money, $partyNames): array {
            $stock = $metric === 'stocks';
            $activation = $metric === 'activations';
            $payment = $metric === 'payments';
            $value = $money ? ($metric === 'dues' ? $row->outstanding() : ($payment ? $row->amount_paise : $row->total_paise)) / 100 : 1;

            return ['id' => $row->id, 'name' => $stock ? ($row->item?->name ?? 'Unavailable item') : $row->number,
                'reference' => $stock ? $row->serial_number.($row->rto_serial_number ? ' / '.$row->rto_serial_number : '') : ($activation ? $row->vehicle_registration : ($payment ? $row->invoice?->number : ($row->status === 'opening' ? 'Opening balance entry' : $row->paymentStatus()))),
                'date' => $row->{$date}->format('d M Y'), 'party' => $activation ? $row->party?->name : ($payment ? $row->invoice?->party?->name : ($stock ? $partyNames->get($row->holder_party_id) : $row->party?->name)),
                'item' => $stock ? $row->item_type->label() : ($activation ? $row->stockUnit?->item?->name : null),
                'status' => $stock && $row->activationClaim ? 'Reserved' : ucfirst($row->status ?? 'posted'), 'value' => $value,
                'cost' => $stock ? $row->cost_paise / 100 : null,
                'url' => $stock || $row->status === 'opening' ? null : ($activation ? route('activations.show', $row->id) : ($payment ? route('payments.index', ['module' => 'payment-in', 'party_id' => $row->invoice->party_id]) : route('invoices.show', ['module' => 'sales-invoice', 'record' => $row->id])))];
        });
        $partyPage = (clone $parties)->orderBy('name')->paginate(8, ['*'], 'party_page', $filters['party_page'] ?? 1);
        $partyRows = $partyPage->getCollection()->map(function (Party $party) use ($totalsByParty, $cards): array {
            $stats = [];
            foreach ($cards as $card) {
                $stats[$card['key']] = $card['allowed'] ? (float) $totalsByParty[$card['key']]->get($party->business_record_id, 0) / ($card['money'] ? 100 : 1) : null;
            }

            return ['id' => $party->business_record_id, 'name' => $party->name, 'district' => $party->district, 'city' => $party->city, 'stats' => $stats];
        });

        return ['filters' => $filters, 'cards' => $cards, 'metric' => $metric, 'money' => $money, 'series' => $series, 'distribution' => $distribution->values(), 'rows' => $rows,
            'total' => $records->total(), 'page' => $records->currentPage(), 'lastPage' => $records->lastPage(), 'interval' => $monthly ? 'Monthly' : 'Daily',
            'parties' => $partyRows, 'partyTotal' => $partyPage->total(), 'partyPage' => $partyPage->currentPage(), 'partyLastPage' => $partyPage->lastPage()];
    }

    /** @param array<string, mixed> $filters
     * @return Builder<Party> */
    private function parties(User $user, array $filters): Builder
    {
        $query = Party::query();
        if ($user->hasModulePermission('parties', 'view')) {
            $query->visibleTo($user);
        } else {
            $query->where('user_id', $user->id)->whereHas('record');
        }
        $query->when($filters['party_group_id'] ?? null, fn (Builder $query, int $id) => $query->where('party_group_id', $id));
        $query->when($filters['party_id'] ?? null, fn (Builder $query, int $id) => $query->where('business_record_id', $id));
        $query->when($filters['district'] ?? null, fn (Builder $query, string $value) => $query->where('district', $value));
        $query->when($filters['party_search'] ?? null, fn (Builder $query, string $value) => $query->where(fn (Builder $query) => $query->where('name', 'like', '%'.$value.'%')->orWhere('reference', 'like', '%'.$value.'%')));

        return $query;
    }

    /** @param array<string, mixed> $filters
     * @param Builder<Party> $partyIds
     * @return array{Builder, string, string, string, bool} */
    private function source(User $user, string $metric, array $filters, Builder $partyIds): array
    {
        if ($metric === 'stocks') {
            $allowed = $user->hasModulePermission('current-stocks', 'view') || $user->hasModulePermission('party-stocks-check', 'view');
            $query = StockUnit::query()->whereIn('holder_party_id', clone $partyIds);
            $status = $filters['stock_status'] ?? 'in_stock';
            if ($status !== 'all') {
                $query->where('status', $status);
            }
            $query->when($filters['serial'] ?? null, fn (Builder $query, string $serial) => $query->where(fn (Builder $query) => $query->where('serial_number', 'like', '%'.$serial.'%')->orWhere('rto_serial_number', 'like', '%'.$serial.'%')));
            $query->when($filters['item_id'] ?? null, fn (Builder $query, int $id) => $query->where('item_id', $id));
            $query->when($filters['item_type'] ?? null, fn (Builder $query, string $type) => $query->where('item_type', $type));
            [$date, $amount, $partyColumn] = ['received_on', '1', 'holder_party_id'];
        } elseif ($metric === 'activations') {
            $allowed = $user->can('viewAny', Activation::class);
            $query = Activation::query()->visibleTo($user)->whereIn('party_id', clone $partyIds);
            $query->when($filters['activation_status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status));
            $query->when($filters['item_id'] ?? null, fn (Builder $query, int $id) => $query->whereHas('stockUnit', fn (Builder $query) => $query->where('item_id', $id)));
            $query->when($filters['item_type'] ?? null, fn (Builder $query, string $type) => $query->whereHas('stockUnit', fn (Builder $query) => $query->where('item_type', $type)));
            [$date, $amount, $partyColumn] = ['activation_date', '1', 'party_id'];
        } else {
            $allowed = $user->hasModulePermission($metric === 'payments' ? 'payment-in' : 'sales-invoice', 'view');
            $invoices = Invoice::query()->visibleTo($user)->where('kind', 'sale')->where('status', 'posted')->whereIn('party_id', clone $partyIds);
            if (! empty($filters['item_id']) || ! empty($filters['item_type'])) {
                $invoices->whereHas('lines', fn (Builder $query) => $query->when($filters['item_id'] ?? null, fn (Builder $query, int $id) => $query->where('item_id', $id))->when($filters['item_type'] ?? null, fn (Builder $query, string $type) => $query->where('item_type', $type)));
            }
            if (! empty($filters['payment_status'])) {
                $operator = ['due' => '>', 'settled' => '=', 'credit' => '<'][$filters['payment_status']];
                $invoices->whereRaw('total_paise - paid_paise - returned_paise '.$operator.' 0');
            }
            if ($metric === 'payments') {
                $query = InvoicePayment::query()->whereIn('invoice_id', (clone $invoices)->select('id'));
                [$date, $amount, $partyColumn] = ['payment_date', 'amount_paise', 'invoice_id'];
            } else {
                $query = $invoices;
                if ($metric === 'dues') {
                    $columns = ['id', 'party_id', 'invoice_date', 'status', 'total_paise', 'paid_paise', 'returned_paise', 'number', 'kind'];
                    $openingAmount = "CASE WHEN opening_balance_type = 'receivable' THEN CAST(opening_balance_paise AS SIGNED) ELSE -CAST(opening_balance_paise AS SIGNED) END";
                    $opening = Party::query()->whereIn('business_record_id', clone $partyIds)->where('opening_balance_paise', '>', 0)
                        ->selectRaw("-business_record_id as id, business_record_id as party_id, COALESCE(opening_balance_date, (SELECT record_date FROM business_records WHERE business_records.id = parties.business_record_id)) as invoice_date, 'opening' as status, $openingAmount as total_paise, 0 as paid_paise, 0 as returned_paise, 'Opening balance' as number, 'sale' as kind");
                    if (! empty($filters['item_id']) || ! empty($filters['item_type'])) {
                        $opening->whereRaw('1 = 0');
                    }
                    if (! empty($filters['payment_status'])) {
                        $operator = ['due' => '>', 'settled' => '=', 'credit' => '<'][$filters['payment_status']];
                        $opening->whereRaw($openingAmount.' '.$operator.' 0');
                    }
                    $ledger = (clone $invoices)->select($columns)->unionAll($opening->toBase());
                    $query = Invoice::query()->fromSub($ledger, 'invoices');
                }
                [$date, $amount, $partyColumn] = ['invoice_date', $metric === 'dues' ? '(CAST(total_paise AS SIGNED) - CAST(paid_paise AS SIGNED) - CAST(returned_paise AS SIGNED))' : 'total_paise', 'party_id'];
            }
        }
        if (! $allowed) {
            $query->whereRaw('1 = 0');
        }
        $query->when($filters['search'] ?? null, function (Builder $query, string $search) use ($metric): void {
            $query->where(function (Builder $query) use ($metric, $search): void {
                foreach (match ($metric) {
                    'stocks' => ['serial_number', 'rto_serial_number'], 'activations' => ['number', 'customer_name', 'vehicle_registration', 'customer_phone'], 'payments' => ['number', 'reference'], default => ['number']
                } as $column) {
                    $query->orWhere($column, 'like', '%'.$search.'%');
                }
                if ($metric === 'stocks') {
                    $query->orWhereHas('item', fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'));
                }
            });
        });
        $query->when($filters['from'] ?? null, fn (Builder $query, string $value) => $query->whereDate($date, '>=', $value));
        $query->when($filters['to'] ?? null, fn (Builder $query, string $value) => $query->whereDate($date, '<=', $value));

        return [$query, $date, $amount, $partyColumn, $allowed];
    }
}
