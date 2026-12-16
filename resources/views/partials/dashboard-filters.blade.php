<div class="dash-periods" aria-label="Date presets">
    <template x-for="(label, key) in periods" :key="key">
        <button type="button" :class="{ 'is-active': filters.period === key }" :aria-pressed="filters.period === key" @click="selectPeriod(key)" x-text="label"></button>
    </template>
</div>
<form class="dash-filters" @submit.prevent="refresh()">
    <div class="dash-custom" x-show="filters.period === 'custom'" x-cloak>
        <label>From date<input type="date" x-model="filters.from" :required="filters.period === 'custom'"></label>
        <label>To date<input type="date" x-model="filters.to" :min="filters.from" :required="filters.period === 'custom'"></label>
    </div>
    @unless($territoryFilters ?? false)
    <label>Party group<select data-searchable="{{ ($nativeSelects ?? false) ? 'false' : 'true' }}" aria-label="Party group" x-model="filters.party_group_id"><option value="">All party groups</option>@foreach($options['groups'] as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select></label>
    <label>Party<select data-searchable="{{ ($nativeSelects ?? false) ? 'false' : 'true' }}" aria-label="Party" x-model="filters.party_id"><option value="">All parties</option>@foreach($options['parties'] as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select></label>
    @endunless
    <label>Item type<select data-searchable="{{ ($nativeSelects ?? false) ? 'false' : 'true' }}" aria-label="Item type" x-model="filters.item_type"><option value="">All item types</option>@foreach($options['types'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
    <label>Item<select data-searchable="{{ ($nativeSelects ?? false) ? 'false' : 'true' }}" aria-label="Item" x-model="filters.item_id"><option value="">All items</option>@foreach($options['items'] as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach</select></label>
    @unless($territoryFilters ?? false)
    <label>Status<select data-searchable="{{ ($nativeSelects ?? false) ? 'false' : 'true' }}" aria-label="Status" x-model="filters.status"><option value="">All statuses</option>@foreach(['pending', 'active', 'rejected', 'replaced', 'draft', 'posted'] as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select></label>
    @endunless
    <label>District<input type="text" x-model="filters.district" placeholder="e.g. Patna" maxlength="100"></label>
    <label class="dash-search">Search<input type="search" x-model="filters.search" placeholder="Record, customer, vehicle or reference" maxlength="100"></label>
    @if($territoryFilters ?? false)
        <label>Stock status<select data-searchable="false" x-model="filters.stock_status"><option value="in_stock">Currently in stock</option><option value="all">All unit statuses</option><option value="activated">Activated</option><option value="sold">Sold</option><option value="returned">Returned</option><option value="replaced">Replaced</option></select></label>
        <label>Activation status<select data-searchable="false" x-model="filters.activation_status"><option value="">All activation statuses</option>@foreach(['pending', 'active', 'rejected', 'replaced'] as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select></label>
        <label>Invoice balance<select data-searchable="false" x-model="filters.payment_status"><option value="">All balances</option><option value="due">Outstanding</option><option value="settled">Settled</option><option value="credit">Credit balance</option></select></label>
        <label>Serial / RTO serial<input type="search" x-model="filters.serial" maxlength="100" placeholder="Find a stock unit"></label>
        <label>Find party<input type="search" x-model="filters.party_search" maxlength="100" placeholder="Party name or reference"></label>
    @endif
    <div class="dash-filter-actions"><button type="button" class="dash-button dash-secondary" @click="reset()">Reset</button><button type="submit" class="dash-button" :disabled="loading">Apply filters <span x-show="activeFilters" x-text="activeFilters" class="dash-counter"></span></button></div>
</form>
