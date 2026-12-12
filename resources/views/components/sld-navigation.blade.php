@php
    $currentModule = request()->route('module') ?? (request()->routeIs('replacements.*') ? (request()->routeIs('replacements.inventory') ? 'replacement-items' : 'replacement') : null) ?? (request()->routeIs('credit-notes.*') || request()->is('workspace/credit-notes*') ? 'credit-notes' : (request()->routeIs('activations.*') ? 'activation' : ''));
    $icons = ['User management' => 'users', 'Activation' => 'shield', 'Parties' => 'users', 'Items' => 'box', 'Purchase' => 'cart', 'Sales' => 'chart', 'Inventory' => 'box', 'Banking & costing' => 'bank', 'GST reports' => 'file', 'Party reports' => 'users', 'Transaction reports' => 'chart'];
@endphp
<a href="{{ route('dashboard') }}" class="nav-dashboard {{ request()->routeIs('dashboard') ? 'selected' : '' }}"><x-sld-icon name="grid" /><span>Overview</span><span class="nav-shortcut">HOME</span></a>
<p class="nav-caption">WORKSPACE</p>
@foreach(\App\ModuleCatalog::menus() as $section => $children)
    @php
        $visible = array_filter($children, fn ($label, $key) => auth()->user()->canAccessModule($key), ARRAY_FILTER_USE_BOTH);
        $active = array_key_exists($currentModule, $children);
    @endphp
    @if(count($visible))
        @if($section === 'GST reports')<p class="nav-caption">INSIGHTS & REPORTS</p>@endif
        <details class="nav-group" @if($active) open @endif>
            <summary><x-sld-icon :name="$icons[$section]" /><span>{{ $section }}</span><x-sld-icon name="chevron" class="nav-chevron" /></summary>
            <div class="nav-children">
                @foreach($visible as $key => $label)
                    <a href="{{ route(\App\ModuleCatalog::isAccess($key) ? 'access.index' : 'workspace.index', $key) }}" class="{{ $currentModule === $key ? 'selected' : '' }}" @if($currentModule === $key) aria-current="page" @endif><span class="nav-dot"></span>{{ $label }}</a>
                @endforeach
            </div>
        </details>
    @endif
@endforeach
