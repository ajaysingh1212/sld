<?php

use App\Models\Activity;
use App\Models\Role;
use App\Models\User;
use Livewire\Livewire;

test('panel settings require authentication and appear in profile navigation', function () {
    $this->get(route('panel.edit'))->assertRedirect(route('login'));
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee(route('panel.edit'), false)->assertSee('Panel settings');
    $this->get(route('panel.edit'))->assertOk()->assertSee('Panel font size')->assertSee('Panel font family');
});

test('panel preferences are saved only for the signed in account and audited', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user);
    Livewire::test('pages::settings.panel')
        ->set('fontSize', 20)->set('fontFamily', 'serif')
        ->call('savePanelSettings')->assertHasNoErrors()
        ->assertDispatched('panel-typography-changed', fontSize: 20, fontFamily: 'serif');

    expect($user->fresh()->panelPreferences())->toBe(['font_size' => 20, 'font_family' => 'serif']);
    expect($other->fresh()->panel_settings)->toBeNull();
    $this->assertDatabaseHas('activities', ['actor_id' => $user->id, 'action' => 'Updated panel settings']);
    expect(Activity::query()->sole()->after)->toBe(['font_size' => 20, 'font_family' => 'serif']);
});

test('saved typography applies to dashboard modules roles and settings', function (string $destination) {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create(['panel_settings' => ['font_size' => 22, 'font_family' => 'mono']]);
    $url = match ($destination) {
        'dashboard' => route('dashboard'),
        'roles' => route('access.index', 'roles'),
        'items' => route('workspace.index', 'items'),
        'settings' => route('panel.edit'),
    };

    $this->actingAs($admin)->get($url)->assertOk()->assertSee('--panel-font-size: 22px;', false)->assertSee("'Courier New'", false);
})->with(['dashboard', 'roles', 'items', 'settings']);

test('invalid panel preferences cannot be persisted', function (int $size, string $family, string $field) {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::settings.panel')->set('fontSize', $size)->set('fontFamily', $family)->call('savePanelSettings')->assertHasErrors($field);

    expect($user->fresh()->panel_settings)->toBeNull();
    $this->assertDatabaseCount('activities', 0);
})->with([
    'too small' => [8, 'instrument', 'fontSize'],
    'too large' => [99, 'instrument', 'fontSize'],
    'unknown family' => [16, 'comic-sans', 'fontFamily'],
    'injected font' => [16, '</style><script>bad()</script>', 'fontFamily'],
]);

test('reset restores readable defaults and persists them', function () {
    $user = User::factory()->create(['panel_settings' => ['font_size' => 22, 'font_family' => 'mono']]);
    $this->actingAs($user);

    Livewire::test('pages::settings.panel')->assertSet('fontSize', 22)->assertSet('fontFamily', 'mono')->call('resetPanelSettings')
        ->assertHasNoErrors()->assertSet('fontSize', 16)->assertSet('fontFamily', 'instrument');

    expect($user->fresh()->panelPreferences())->toBe(['font_size' => 16, 'font_family' => 'instrument']);
});

test('invalid stored typography safely falls back without injecting CSS', function () {
    $user = User::factory()->create(['panel_settings' => ['font_size' => 999, 'font_family' => '</style><script>bad()</script>']]);

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSee('--panel-font-size: 16px;', false)->assertDontSee('<script>bad()</script>', false);
});
