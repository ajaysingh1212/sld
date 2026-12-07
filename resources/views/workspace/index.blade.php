<x-layouts::app :title="$title">
    @php $canView = auth()->user()->hasModulePermission($module, 'view'); @endphp
    <div class="page-heading"><div><div class="eyebrow">{{ $report ? 'INSIGHTS & REPORTS' : 'WORKSPACE' }}</div><h1>{{ $title }}<span class="heading-dot">.</span></h1><p class="muted">{{ $report ? 'Reports use posted entries within your data visibility.' : 'Your records, organized and searchable. Every change has a history.' }}</p></div>@if(! $report && auth()->user()->hasModulePermission($module, 'create'))<x-action-icon action="create" :label="'Create '.strtolower($title)" :href="route('workspace.create', $module)" class="page-create-action" />@endif</div>
    @if($notice)<div class="alert info"><x-sld-icon name="file" /><p>{{ $notice }}</p></div>@endif
    <section class="card datatable-card" aria-label="{{ $title }} data table">
        <x-datatable-controls :action="route('workspace.index', $module)" :filters="$filters" placeholder="Search name or reference...">
            @if($report)<label class="datatable-date"><span>From</span><input type="date" name="from" value="{{ request('from') }}" aria-label="From date" /></label><label class="datatable-date"><span>To</span><input type="date" name="to" value="{{ request('to') }}" aria-label="To date" /></label><select name="party_id" aria-label="Filter by party"><option value="">All parties</option>@foreach($parties as $party)<option value="{{ $party->id }}" @selected(request('party_id') == $party->id)>{{ $party->name }}</option>@endforeach</select>@endif
        </x-datatable-controls>
        @if($stockRows === null && $canView)<div class="table-summary"><span>Totals reflect all matching records</span><span>Gross entry total <strong>₹ {{ number_format($total / 100, 2) }}</strong></span></div>@endif
        <div class="table-wrap"><table class="sld-datatable"><thead>
        @if($stockRows !== null)
            <tr><x-datatable-heading column="name" :filters="$filters">ITEM</x-datatable-heading><x-datatable-heading column="in" :filters="$filters">STOCK IN</x-datatable-heading><x-datatable-heading column="out" :filters="$filters">STOCK OUT</x-datatable-heading><x-datatable-heading column="balance" :filters="$filters">BALANCE</x-datatable-heading></tr>
        @else
            <tr><x-datatable-heading column="name" :filters="$filters">NAME / REFERENCE</x-datatable-heading>@if($canView)<x-datatable-heading column="record_date" :filters="$filters">DATE</x-datatable-heading>@if($report)<x-datatable-heading column="module" :filters="$filters">MODULE</x-datatable-heading>@endif<th>CREATED BY</th><th>VISIBILITY</th><x-datatable-heading column="status" :filters="$filters">STATUS</x-datatable-heading><x-datatable-heading column="total_paise" :filters="$filters" class="text-right">AMOUNT</x-datatable-heading>@endif @if(! $report)<th>ACTIONS</th>@endif</tr>
        @endif
        </thead><tbody>
        @if($stockRows !== null)
            @forelse($stockRows as $row)<tr><td class="record-name">{{ $row['name'] }}</td><td>{{ $row['in'] }}</td><td>{{ $row['out'] }}</td><td><span class="status posted">{{ $row['balance'] }} units</span></td></tr>@empty<tr><td colspan="4"><div class="empty-state"><x-sld-icon name="box" /><strong>No stock movements yet</strong><p>Post a purchase entry or adjust your filters.</p></div></td></tr>@endforelse
        @else
            @forelse($records as $record)
                <tr><td><span class="record-name">{{ $record->name }}</span><small class="table-subtext">{{ $record->reference ?? '#'.str_pad($record->id, 5, '0', STR_PAD_LEFT) }}</small></td>
                @if($canView)<td>{{ $record->record_date->format('d M Y') }}</td>@if($report)<td>{{ \App\ModuleCatalog::all()[$record->module] }}</td>@endif<td>{{ $record->creator->name }}</td><td><span class="visibility-pill">{{ $record->group?->name ?? 'Private' }}</span></td><td><span class="status {{ $record->status }}">{{ ucfirst($record->status) }}</span></td><td class="amount">₹ {{ number_format($record->total_paise / 100, 2) }}</td>@endif
                @if(! $report)<td><div class="row-actions">@if($canView)<x-action-icon action="view" :label="'View '.$record->name" :href="route('workspace.show', [$module, $record->id])" />@endif @if(auth()->user()->hasModulePermission($module, 'edit'))<x-action-icon action="edit" :label="'Edit '.$record->name" :href="route('workspace.edit', [$module, $record->id])" />@endif @if(auth()->user()->hasModulePermission($module, 'delete'))<x-delete-action :action="route('workspace.destroy', [$module, $record->id])" :name="$record->name" :label="'Delete '.$record->name" />@endif</div></td>@endif</tr>
            @empty<tr><td colspan="9"><div class="empty-state"><span class="empty-icon"><x-sld-icon :name="$report ? 'chart' : 'file'" /></span><strong>No records found</strong><p>{{ $report ? 'Posted transactions will appear here when available.' : 'Create your first record or try a different search.' }}</p></div></td></tr>@endforelse
        @endif
        </tbody></table></div>
        <x-datatable-footer :paginator="$stockRows ?? $records" />
    </section>
</x-layouts::app>
