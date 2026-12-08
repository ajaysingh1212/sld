<x-layouts::app :title="$title">
    <div class="page-heading">
        <div><div class="eyebrow">USER MANAGEMENT</div><h1>{{ $title }}<span class="heading-dot">.</span></h1><p class="muted">{{ $module === 'activity' ? 'A permanent history of who changed what and when.' : 'The right people. The right access. One secure workspace.' }}</p></div>
        @if($module !== 'activity')<x-action-icon action="create" :label="'Create '.strtolower($title)" :href="route('access.create', $module)" class="page-create-action" />@endif
    </div>
    @if($module === 'roles')
        <div class="access-intro"><span class="access-intro-icon"><x-sld-icon name="shield" /></span><div><strong>Build access around your people</strong><p>Create roles, choose menus and fine-tune every action. View, edit and delete controls are available in each row.</p></div><span class="access-intro-badge">{{ number_format($entries->total()) }} roles</span></div>
    @elseif($module === 'permissions')
        <div class="alert info"><x-sld-icon name="shield" /><p>Create reusable permission sets and assign them to roles. Admin and Super Admin have full project access.</p></div>
    @elseif($module === 'groups')
        <div class="alert info"><x-sld-icon name="users" /><p>Members see records shared with their group. Module permissions still control edit and delete access.</p></div>
    @endif
    <section class="card datatable-card" aria-label="{{ $title }} data table">
        <x-datatable-controls :action="route('access.index', $module)" :filters="$filters" :placeholder="$module === 'activity' ? 'Search actor, action or record...' : 'Search '.strtolower($title).'...'" />
        <div class="table-wrap"><table class="sld-datatable"><thead>
        @if($module === 'activity')
            <tr><x-datatable-heading column="created_at" :filters="$filters">WHEN</x-datatable-heading><x-datatable-heading column="actor_name" :filters="$filters">WHO</x-datatable-heading><x-datatable-heading column="action" :filters="$filters">ACTION</x-datatable-heading><x-datatable-heading column="description" :filters="$filters">RECORD</x-datatable-heading><th>DETAILS</th></tr>
        @else
            <tr><x-datatable-heading column="name" :filters="$filters">NAME</x-datatable-heading>
                @if($module === 'permissions')<th>DESCRIPTION</th><x-datatable-heading column="roles_count" :filters="$filters">ROLES</x-datatable-heading>
                @elseif($module === 'users')<x-datatable-heading column="email" :filters="$filters">EMAIL / ROLE</x-datatable-heading>
                @elseif($module === 'groups')<x-datatable-heading column="members_count" :filters="$filters">MEMBERS</x-datatable-heading>
                @else<th>TYPE</th><x-datatable-heading column="users_count" :filters="$filters">USERS</x-datatable-heading>@endif
                <x-datatable-heading column="created_at" :filters="$filters">CREATED</x-datatable-heading><th>ACTIONS</th>
            </tr>
        @endif
        </thead><tbody>
        @forelse($entries as $entry)
            @if($module === 'activity')
                <tr><td>{{ $entry->created_at->format('d M Y H:i:s') }}</td><td>{{ $entry->actor_name ?? $entry->actor?->name ?? 'Removed user' }}</td><td><span class="visibility-pill">{{ $entry->action }}</span></td><td>{{ $entry->description }}<small class="table-subtext">{{ class_basename($entry->subject_type) }} #{{ $entry->subject_id }}</small></td><td><details class="audit-details"><summary class="action-icon action-view" aria-label="View change details" title="View change details"><x-sld-icon name="eye" /></summary><strong>Before</strong><pre>{{ json_encode($entry->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre><strong>After</strong><pre>{{ json_encode($entry->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details></td></tr>
            @else
                <tr><td><div class="table-identity"><span class="table-identity-icon"><x-sld-icon :name="in_array($module, ['roles', 'permissions'], true) ? 'shield' : 'users'" /></span><span class="record-name">{{ $entry->name }}<small class="table-subtext">#{{ str_pad($entry->id, 4, '0', STR_PAD_LEFT) }}</small></span></div></td>
                <td>@if($module === 'permissions'){{ $entry->description ?: 'No description' }}<small class="table-subtext">{{ $entry->roles->pluck('name')->implode(', ') ?: 'No roles assigned' }}</small>@elseif($module === 'users'){{ $entry->email }}<small class="table-subtext">{{ $entry->role?->name ?? 'Unassigned' }}</small>@elseif($module === 'groups'){{ $entry->members_count }} members @else<span class="visibility-pill">{{ $entry->system_key ? 'System role' : 'Custom role' }}</span>@endif</td>
                @if($module === 'roles')<td>{{ $entry->users_count }}</td>@elseif($module === 'permissions')<td>{{ $entry->roles_count }}</td>@endif
                <td>{{ $entry->created_at?->format('d M Y') }}</td>
                <td><div class="row-actions">
                    <x-action-icon action="view" :label="'View '.$entry->name" :href="route('access.show', [$module, $entry->id])" />
                    <x-action-icon action="edit" :label="'Edit '.$entry->name" :href="route('access.edit', [$module, $entry->id])" />
                    @if($module !== 'activity')
                        @php
                            $reason = null;
                            if ($entry instanceof \App\Models\Role && $entry->isProtected()) {
                                $reason = 'Administrator roles are protected';
                            } elseif ($entry instanceof \App\Models\Role && $entry->users_count > 0) {
                                $reason = 'Reassign '.$entry->users_count.' users before deleting this role';
                            } elseif ($entry instanceof \App\Models\User && $entry->id === auth()->id()) {
                                $reason = 'This account is protected from deletion here';
                            }
                        @endphp
                        <x-delete-action :action="route('access.destroy', [$module, $entry->id])" :name="$entry->name" :label="'Delete '.$entry->name" :disabled="$reason !== null" :reason="$reason" />
                    @endif
                </div></td></tr>
            @endif
        @empty
            <tr><td colspan="6"><div class="empty-state"><span class="empty-icon"><x-sld-icon name="users" /></span><strong>No matching {{ strtolower($title) }}</strong><p>Try a different search or create your first entry.</p></div></td></tr>
        @endforelse
        </tbody></table></div>
        <x-datatable-footer :paginator="$entries" />
    </section>
</x-layouts::app>
