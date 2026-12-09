<?php

use App\Models\Activity;
use App\PanelPreferences;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Panel settings')] class extends Component {
    public int $fontSize = 16;

    public string $fontFamily = 'instrument';

    public function mount(): void
    {
        $settings = Auth::user()->panelPreferences();
        $this->fontSize = $settings['font_size'];
        $this->fontFamily = $settings['font_family'];
    }

    public function savePanelSettings(): void
    {
        $data = $this->validate([
            'fontSize' => ['required', 'integer', Rule::in(PanelPreferences::SIZES)],
            'fontFamily' => ['required', 'string', Rule::in(array_keys(PanelPreferences::FONTS))],
        ]);
        DB::transaction(function () use ($data): void {
            $user = Auth::user();
            $before = $user->panelPreferences();
            $settings = ['font_size' => (int) $data['fontSize'], 'font_family' => $data['fontFamily']];
            $user->forceFill(['panel_settings' => $settings])->save();
            Activity::record($user, 'Updated panel settings', $user, $before, $settings);
        });
        $this->dispatch('panel-typography-changed', fontSize: $this->fontSize, fontFamily: $this->fontFamily);
        Flux::toast(variant: 'success', text: 'Panel settings saved for your account.');
    }

    public function resetPanelSettings(): void
    {
        $this->fontSize = 16;
        $this->fontFamily = 'instrument';
        $this->savePanelSettings();
    }
}; ?>

<section class="w-full panel-settings-page">
    @include('partials.settings-heading')
    <x-pages::settings.layout heading="Panel settings" subheading="Make every screen comfortable to read. Your choices are saved with your account.">
        <div class="invoice-settings-tabs"><a class="button secondary" href="{{ route('panel.edit') }}">Typography</a><a class="button secondary" href="{{ route('company.edit') }}">Company &amp; invoices</a></div>
        <form wire:submit="savePanelSettings" class="panel-preferences-form" x-data="panelTypography">
            <div class="panel-preferences-intro"><span class="stat-icon violet"><x-sld-icon name="type" /></span><div><h2>Your panel. Your reading style.</h2><p class="muted">Applies to navigation, forms, tables, reports and settings.</p></div></div>
            <label class="form-field"><span>Font size</span><select wire:model="fontSize" @change="previewSize($event.target.value)" aria-label="Panel font size">@foreach(\App\PanelPreferences::SIZES as $size)<option value="{{ $size }}">{{ $size }} px{{ $size === 16 ? ' · Recommended' : '' }}</option>@endforeach</select>@error('fontSize')<small class="field-error">{{ $message }}</small>@enderror</label>
            <label class="form-field"><span>Font style / family</span><select wire:model="fontFamily" @change="previewFamily($event.target.value)" aria-label="Panel font family">@foreach(\App\PanelPreferences::FONTS as $key => $font)<option value="{{ $key }}">{{ $font['label'] }}</option>@endforeach</select>@error('fontFamily')<small class="field-error">{{ $message }}</small>@enderror</label>
            <div class="typography-preview"><span class="eyebrow">LIVE PREVIEW</span><h2>A clearer view of your business</h2><p>Sales, purchases and stock — comfortably readable on every screen.</p><div><span class="status posted">Posted</span><strong>₹ 12,450.00</strong></div></div>
            <p class="muted">Changes preview immediately. Save to keep them across pages, browsers and future sign-ins.</p>
            <div class="form-footer"><button type="button" class="button secondary" wire:click="resetPanelSettings">Reset to default</button><x-action-icon action="save" label="Save panel settings" type="submit" wire:loading.attr="disabled" /></div>
        </form>
    </x-pages::settings.layout>
</section>
