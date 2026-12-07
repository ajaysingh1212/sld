<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head')
</head>
<body class="sld-app" x-data="sldWorkspace" :data-layout="layout" :data-color="color" :class="{ 'sld-wide': wide, 'mobile-nav-open': mobileOpen }" @keydown.escape.window="settingsOpen = false; mobileOpen = false">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <div class="mobile-overlay" x-cloak x-show="mobileOpen" @click="mobileOpen = false"></div>
    <aside class="sld-sidebar" aria-label="Main navigation">
        <a class="sld-brand" href="{{ route('dashboard') }}"><span class="brand-symbol">s<span>l</span>d<span class="brand-dot">.</span></span><span class="brand-copy">DEVICE MANAGEMENT<span>CONNECTED. IN CONTROL.</span></span></a>
        <button class="nav-mobile-close icon-button" @click="mobileOpen = false" aria-label="Close navigation"><x-sld-icon name="close" /></button>
        <div class="workspace-label"><span class="workspace-avatar">S</span><div>SLD Workspace<small>{{ auth()->user()->role?->name ?? 'Access pending' }}</small></div><span class="live-dot"></span></div>
        <nav class="sld-nav"><x-sld-navigation /></nav>
        <div class="sidebar-bottom">
            <div class="secure-note"><x-sld-icon name="shield" /><div>Your workspace, secured<small>Access is permission controlled</small></div></div>
            <a class="sidebar-user" href="{{ route('profile.edit') }}"><span class="user-avatar">{{ auth()->user()->initials() }}</span><div>{{ auth()->user()->name }}<small>{{ auth()->user()->role?->name ?? 'No role assigned' }}</small></div><x-sld-icon name="settings" /></a>
        </div>
    </aside>
    <div class="sld-shell">
        <header class="sld-topbar">
            <div class="topbar-left"><button class="icon-button mobile-menu-button" @click="mobileOpen = !mobileOpen" aria-label="Open navigation"><x-sld-icon name="menu" /></button><span class="breadcrumb">Workspace <span>/</span> <strong>{{ $title ?? 'Overview' }}</strong></span></div>
            <div class="topbar-actions"><span class="today-label">{{ now()->format('D, d M Y') }}</span><span class="topbar-divider"></span><button class="icon-button" @click="$flux.appearance = $flux.dark ? 'light' : 'dark'" aria-label="Toggle light or dark mode"><x-sld-icon name="sun" /></button><button class="icon-button" @click="settingsOpen = !settingsOpen" aria-label="Customize workspace" :aria-expanded="settingsOpen"><x-sld-icon name="settings" /></button><span class="user-avatar small">{{ auth()->user()->initials() }}</span><form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="icon-button" aria-label="Log out" data-test="logout-button"><x-sld-icon name="logout" /></button></form></div>
        </header>
        <main id="main-content" class="sld-content">
            @if(session('success'))<div class="alert success" role="status"><x-sld-icon name="shield" />{{ session('success') }}</div>@endif
            @if($errors->any())<div class="alert error" role="alert"><div><strong>Please check the following</strong>@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div></div>@endif
            {{ $slot }}
            <footer class="sld-footer"><span>© {{ now()->year }} SLD. Built for a connected business.</span><span><i class="live-dot"></i> Workspace online</span></footer>
        </main>
    </div>
    <div class="settings-overlay" x-cloak x-show="settingsOpen" @click="settingsOpen = false"></div>
    <section class="appearance-panel" x-cloak x-show="settingsOpen" x-transition role="dialog" aria-modal="true" aria-labelledby="appearance-title" x-trap.inert.noscroll="settingsOpen">
        <div class="panel-heading"><div><span class="eyebrow">MAKE IT YOURS</span><h2 id="appearance-title">Workspace appearance</h2></div><button class="icon-button" @click="settingsOpen = false" aria-label="Close appearance settings"><x-sld-icon name="close" /></button></div>
        <p class="muted">A workspace that fits the way you work. Preferences are saved in this browser.</p>
        <a href="{{ route('panel.edit') }}" class="panel-settings-link"><x-sld-icon name="type" /><span>Font size & style<small>Open account panel settings</small></span><x-sld-icon name="chevron" /></a>
        <label class="field-label">Appearance</label><div class="option-grid three"><template x-for="mode in ['light', 'dark', 'system']"><button class="option-button" :class="{ active: $flux.appearance === mode }" @click="$flux.appearance = mode" x-text="mode"></button></template></div>
        <label class="field-label">Navigation position</label><div class="option-grid"><template x-for="position in ['left', 'right', 'top', 'bottom', 'floating']"><button class="option-button layout-option" :class="{ active: layout === position }" @click="layout = position" :aria-pressed="layout === position"><span class="layout-preview" :data-preview="position"><i></i></span><span x-text="position"></span></button></template></div>
        <label class="field-label">Accent color</label><div class="color-options"><template x-for="swatch in ['violet', 'blue', 'emerald', 'rose', 'amber']"><button class="color-swatch" :data-swatch="swatch" :class="{ active: color === swatch }" @click="color = swatch" :aria-label="swatch + ' accent'" :aria-pressed="color === swatch"></button></template></div>
        <label class="width-option"><span><strong>Full width</strong><small>Use all available workspace space</small></span><input type="checkbox" x-model="wide" /></label>
        <button class="button secondary" @click="layout = 'left'; color = 'violet'; wide = false; $flux.appearance = 'system'">Reset appearance</button>
    </section>
    @persist('toast')<flux:toast.group><flux:toast /></flux:toast.group>@endpersist
    @fluxScripts
</body>
</html>
