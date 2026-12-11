@props(['permissions' => [], 'overrides' => false, 'readOnly' => false])
@php
    $rows = [];
    foreach (\App\ModuleCatalog::menus() as $section => $children) {
        foreach ($children as $key => $label) {
            $restricted = in_array($key, ['roles', 'permissions', 'users', 'groups'], true);
            $actions = \App\ModuleCatalog::assignableActions($key);
            $rows[] = ['key' => $key, 'label' => $label, 'section' => $section, 'actions' => $actions];
        }
    }
    $initial = ! $readOnly && session()->hasOldInput() ? old('permissions', []) : $permissions;
    $enabled = ! $readOnly && session()->hasOldInput() ? old('override_modules', []) : array_keys($permissions);
@endphp
<div class="permission-editor" x-data="permissionMatrix({ rows: @js($rows), initial: @js($initial), enabled: @js($enabled), overrides: @js($overrides) })">
    <div class="permission-toolbar">
        <div class="permission-progress"><span class="permission-progress-icon"><x-sld-icon name="shield" /></span><div><strong><span x-text="selectedCount()">0</span> <span class="muted">of <span x-text="totalCount()">0</span> permissions selected</span></strong><p class="muted">Choose access at project, menu or module level.</p></div></div>
        @unless($readOnly)
            <label class="bulk-checkbox project-select"><input type="checkbox" aria-label="Select all project permissions" :checked="allSelected()" :indeterminate="someSelected()" @change="setAll($event.target.checked)" /><span>Select all project</span></label>
            <label class="search-field permission-search"><x-sld-icon name="search" /><input type="search" x-model="search" placeholder="Find a menu..." aria-label="Search permission menus" /></label>
        @endunless
    </div>
    <div class="permission-matrix table-wrap"><table>
        <thead><tr><th>MENU / MODULE</th>@if($overrides)<th>OVERRIDE ROLE</th>@endif
        @foreach(['view', 'create', 'edit', 'delete'] as $action)<th>@if(! $readOnly)<label class="column-checkbox"><input type="checkbox" aria-label="Select all {{ $action }} permissions" :checked="columnAll('{{ $action }}')" :indeterminate="columnSome('{{ $action }}')" @change="setColumn('{{ $action }}', $event.target.checked)" /><span>{{ strtoupper($action) }}</span></label>@else{{ strtoupper($action) }}@endif</th>@endforeach
        <th>ALL</th></tr></thead>
        @foreach(\App\ModuleCatalog::menus() as $section => $children)
        <tbody x-show="sectionMatches(@js($section))">
            <tr class="permission-section"><td colspan="{{ $overrides ? 7 : 6 }}"><div class="permission-section-heading"><span><x-sld-icon name="grid" />{{ $section }}<small>{{ count($children) }} modules</small></span>@unless($readOnly)<label class="bulk-checkbox"><input type="checkbox" aria-label="Select all {{ $section }} permissions" :checked="allSelected(keys(@js($section)))" :indeterminate="someSelected(keys(@js($section)))" @change="setRows(keys(@js($section)), $event.target.checked)" /><span>All in this menu</span></label>@endunless</div></td></tr>
            @foreach($children as $key => $label)
            @php $viewOnly = \App\ModuleCatalog::isReport($key) || $key === 'activity'; $restricted = in_array($key, ['roles', 'permissions', 'users', 'groups'], true); @endphp
            <tr x-show="matches('{{ $key }}')">
                <td><span class="permission-module-name">{{ $label }}</span>@if($restricted)<small class="table-subtext">Admin & super admin only</small>@elseif($key === 'activation')<small class="table-subtext">Requests only; approval and edits by administrators</small>@elseif($viewOnly)<small class="table-subtext">Read-only report</small>@endif</td>
                @if($overrides)<td><input type="checkbox" name="override_modules[]" value="{{ $key }}" x-model="enabled" aria-label="Override {{ $label }} permissions" @checked(in_array($key, $enabled, true)) @disabled($restricted || $readOnly) /></td>@endif
                @foreach(['view', 'create', 'edit', 'delete'] as $action)
                <td><input type="checkbox" name="permissions[{{ $key }}][]" value="{{ $action }}" x-model="selected['{{ $key }}']" @change="enable('{{ $key }}')" aria-label="{{ ucfirst($action).' '.$label }}" @checked(in_array($action, $initial[$key] ?? [], true)) @disabled($readOnly || !in_array($action, \App\ModuleCatalog::assignableActions($key), true)) /></td>
                @endforeach
                <td><input type="checkbox" aria-label="All {{ $label }} permissions" :checked="allSelected(['{{ $key }}'])" :indeterminate="someSelected(['{{ $key }}'])" @change="setRows(['{{ $key }}'], $event.target.checked)" @disabled($restricted || $readOnly) /></td>
            </tr>
            @endforeach
        </tbody>
        @endforeach
    </table></div>
    <div class="permission-empty muted" x-cloak x-show="!rows.some(row => matches(row.key))">No menus match your search.</div>
</div>
