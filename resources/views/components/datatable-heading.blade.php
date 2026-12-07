@props(['column', 'filters'])
@php $active = $filters['sort'] === $column; $direction = $active && $filters['direction'] === 'asc' ? 'desc' : 'asc'; @endphp
<th {{ $attributes }} aria-sort="{{ $active ? ($filters['direction'] === 'asc' ? 'ascending' : 'descending') : 'none' }}"><a class="datatable-sort" href="{{ request()->fullUrlWithQuery(['sort' => $column, 'direction' => $direction, 'page' => 1]) }}">{{ $slot }}<x-sld-icon :name="$active ? ($filters['direction'] === 'asc' ? 'sort-up' : 'sort-down') : 'sort'" /></a></th>
