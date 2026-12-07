<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance

@php
    $panelSettings = auth()->user()?->panelPreferences() ?? \App\PanelPreferences::defaults();
    $panelFontStack = \App\PanelPreferences::FONTS[$panelSettings['font_family']]['stack'];
@endphp
<style id="panel-typography">
    :root {
        --panel-font-size: {{ $panelSettings['font_size'] }}px;
        --panel-font-family: {!! $panelFontStack !!};
        --font-sans: var(--panel-font-family);
        font-size: var(--panel-font-size);
    }
    .sld-app { font-family: var(--panel-font-family); }
</style>
