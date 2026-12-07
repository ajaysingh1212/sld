<?php

namespace App;

final class PanelPreferences
{
    public const SIZES = [14, 16, 18, 20, 22];

    public const FONTS = [
        'instrument' => ['label' => 'Instrument Sans', 'stack' => "'Instrument Sans', 'Segoe UI', sans-serif"],
        'system' => ['label' => 'System / Segoe UI', 'stack' => "'Segoe UI', system-ui, sans-serif"],
        'arial' => ['label' => 'Arial', 'stack' => 'Arial, Helvetica, sans-serif'],
        'serif' => ['label' => 'Georgia', 'stack' => "Georgia, 'Times New Roman', serif"],
        'mono' => ['label' => 'Monospace', 'stack' => "'Courier New', ui-monospace, monospace"],
    ];

    /** @return array{font_size: int, font_family: string} */
    public static function defaults(): array
    {
        return ['font_size' => 16, 'font_family' => 'instrument'];
    }
}
