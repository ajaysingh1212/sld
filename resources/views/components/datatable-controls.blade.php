@props(['action', 'filters', 'placeholder' => 'Search records...'])
<form class="datatable-controls" method="GET" action="{{ $action }}" x-data>
    <label class="datatable-length"><span>Show</span><select name="per_page" aria-label="Rows per page" @change="$el.form.requestSubmit()">@foreach(\App\DataTable::PAGE_SIZES as $size)<option value="{{ $size }}" @selected($filters['per_page'] === $size)>{{ $size }}</option>@endforeach</select><span>entries</span></label>
    <input type="hidden" name="sort" value="{{ $filters['sort'] }}" /><input type="hidden" name="direction" value="{{ $filters['direction'] }}" />
    <div class="datatable-extra-filters">{{ $slot }}</div>
    <label class="search-field"><x-sld-icon name="search" /><input type="search" name="search" value="{{ $filters['search'] }}" placeholder="{{ $placeholder }}" aria-label="Search table" maxlength="100" /></label>
    <x-action-icon action="search" label="Search table" type="submit" />
    <x-action-icon action="reset" label="Reset table filters" :href="$action" />
</form>
