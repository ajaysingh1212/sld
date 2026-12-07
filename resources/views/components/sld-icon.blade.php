@props(['name' => 'grid'])
@php
$paths = [
    'edit' => 'm16 3 5 5 M3 21l5-1L21 7a3 3 0 0 0-4-4L4 16z',
    'eye' => 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0',
    'trash' => 'M3 6h18 M9 6V3h6v3 M5 6l1 15h12l1-15 M10 10v7 M14 10v7',
    'save' => 'M4 3h13l4 4v14H3V3z M7 3v6h9V3 M7 21v-8h10v8',
    'sort' => 'm8 9 4-4 4 4 M8 15l4 4 4-4',
    'sort-up' => 'm7 14 5-5 5 5',
    'sort-down' => 'm7 10 5 5 5-5',
    'reset' => 'M3 4v6h6 M3 10a9 9 0 1 1 1 8',
    'type' => 'M3 5h12 M9 5v16 M5 21h8 M16 12h6 M19 12v9',
    'grid' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
    'users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M16 3a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-3.87 M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0',
    'box' => 'M21 8l-9 5-9-5 M12 22V13 M3 8l9-5 9 5v10l-9 5-9-5z M7 5l10 6',
    'cart' => 'M2 3h3l3 12h11l3-9H6 M10 21h.01 M18 21h.01',
    'chart' => 'M3 3v18h18 M7 14l4-4 4 3 6-8',
    'bank' => 'M3 10h18 M12 3l10 6H2z M5 10v8 M10 10v8 M14 10v8 M19 10v8 M2 21h20 M3 18h18',
    'file' => 'M14 2H5v20h14V7z M14 2v6h5 M8 12h8 M8 16h8',
    'arrow' => 'M7 17 17 7 M7 7h10v10',
    'plus' => 'M12 5v14 M5 12h14',
    'search' => 'M21 21l-5-5 M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0',
    'settings' => 'M12 8a4 4 0 1 1 0 8 4 4 0 0 1 0-8 M12 2v3 M12 19v3 M2 12h3 M19 12h3 M5 5l2 2 M17 17l2 2 M5 19l2-2 M17 7l2-2',
    'chevron' => 'm9 5 7 7-7 7',
    'shield' => 'M12 3 3 7v6c0 5 9 9 9 9s9-4 9-9V7z M8 12l3 3 5-6',
    'sun' => 'M12 3v2 M12 19v2 M3 12h2 M19 12h2 M5 5l2 2 M17 17l2 2 M5 19l2-2 M17 7l2-2 M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0',
    'menu' => 'M3 6h18 M3 12h18 M3 18h18',
    'close' => 'm6 6 12 12 M6 18 18 6',
    'clock' => 'M12 8v5l3 2 M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0',
    'logout' => 'M9 3H3v18h6 M9 12h13 M18 8l4 4-4 4',
];
@endphp
<svg {{ $attributes->class(['sld-icon']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$name] ?? $paths['grid'] }}" /></svg>
