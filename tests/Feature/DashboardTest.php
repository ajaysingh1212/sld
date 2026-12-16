<?php

use App\Models\Activation;
use App\Models\BusinessRecord;
use App\Models\Role;
use App\Models\User;

test('dashboard activation filters combine party group party item type item status district and date', function () {
    $this->travelTo(now()->setDate(2026, 12, 16));
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $group = BusinessRecord::factory()->create(['module' => 'party-groups']);
    $matching = Activation::factory()->create(['activation_date' => '2026-12-16', 'status' => 'active']);
    $matching->party->update(['party_group_id' => $group->id]);
    Activation::factory()->create(['activation_date' => '2026-12-15', 'status' => 'pending']);
    $filters = ['metric' => 'activations', 'period' => 'custom', 'from' => '2026-12-16', 'to' => '2026-12-16',
        'party_group_id' => $group->id, 'party_id' => $matching->party_id, 'item_id' => $matching->stockUnit->item_id,
        'item_type' => 'electric', 'status' => 'active', 'district' => 'Patna', 'search' => $matching->number];
    $response = $this->actingAs($admin)->getJson(route('dashboard', $filters))->assertOk()
        ->assertJsonPath('total', 1)->assertJsonPath('rows.0.name', $matching->number)->assertJsonPath('series.0.value', 1);
    expect(collect($response->json('cards'))->keyBy('key')['activations']['value'])->toBe(1);
    foreach (['party_id' => 999999, 'party_group_id' => 999999, 'item_id' => 999999, 'item_type' => 'fuel', 'district' => 'Gaya', 'status' => 'pending', 'search' => 'not-a-record'] as $key => $value) {
        $this->getJson(route('dashboard', array_replace($filters, [$key => $value])))->assertOk()->assertJsonPath('total', 0)->assertJsonCount(0, 'series');
    }
});

test('dashboard presets resolve correct calendar boundaries', function (string $period, string $from, string $to) {
    $this->travelTo(now()->setDate(2026, 12, 16));
    $this->actingAs(User::factory()->create())->getJson(route('dashboard', ['period' => $period]))
        ->assertOk()->assertJsonPath('filters.from', $from)->assertJsonPath('filters.to', $to);
})->with([
    ['today', '2026-12-16', '2026-12-16'], ['this_week', '2026-12-14', '2026-12-20'],
    ['last_week', '2026-12-07', '2026-12-13'], ['this_month', '2026-12-01', '2026-12-31'],
    ['last_month', '2026-11-01', '2026-11-30'], ['this_year', '2026-01-01', '2026-12-31'],
]);

test('dashboard rejects invalid filters and reversed or incomplete custom dates', function (array $filters, string $field) {
    $this->actingAs(User::factory()->create())->getJson(route('dashboard', $filters))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    [['period' => 'custom'], 'from'],
    [['period' => 'custom', 'from' => '2026-12-16', 'to' => '2026-12-15'], 'to'],
    [['period' => 'yesterday'], 'period'], [['item_type' => 'invalid'], 'item_type'], [['metric' => 'invalid'], 'metric'],
]);

test('dashboard cannot reveal other parties activations even with forged filters', function () {
    $own = Activation::factory()->create();
    $other = Activation::factory()->create();
    $this->actingAs($own->party->user)->getJson(route('dashboard'))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.name', $own->number)->assertDontSee($other->number);
    $this->getJson(route('dashboard', ['party_id' => $other->party_id]))->assertOk()->assertJsonPath('total', 0);
    $this->actingAs(User::factory()->create())->getJson(route('dashboard'))->assertOk()->assertJsonPath('total', 0);
});

test('dashboard sales totals charts and paginated lists use posted accessible records without rounding away paise', function () {
    $role = Role::factory()->create(['permissions' => ['sales-invoice' => ['view']]]);
    $user = User::factory()->for($role)->create();
    BusinessRecord::factory()->posted()->count(13)->create(['module' => 'sales-invoice', 'created_by' => $user->id, 'total_paise' => 12345, 'record_date' => '2026-12-16']);
    BusinessRecord::factory()->create(['module' => 'sales-invoice', 'created_by' => $user->id, 'total_paise' => 900000]);
    BusinessRecord::factory()->posted()->create(['module' => 'sales-invoice', 'total_paise' => 900000]);
    $response = $this->actingAs($user)->getJson(route('dashboard', ['metric' => 'sales']))->assertOk()
        ->assertJsonPath('total', 13)->assertJsonCount(12, 'rows')->assertJsonPath('lastPage', 2)
        ->assertJsonPath('series.0.value', 1604.85)->assertJsonPath('series.0.open', 123.45)->assertJsonPath('series.0.high', 123.45);
    expect(collect($response->json('cards'))->keyBy('key')['sales']['value'])->toBe(1604.85);
    $this->getJson(route('dashboard', ['metric' => 'sales', 'page' => 2]))->assertOk()->assertJsonCount(1, 'rows');
    $this->getJson(route('dashboard', ['metric' => 'purchases']))->assertOk()->assertJsonPath('total', 0);
});

test('guests are redirected to the login page', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $team = $user->currentTeam;

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard'));

    $response->assertOk();
});

test('dashboard fills inactive dates and calculates actual record amount candles', function () {
    $user = User::factory()->for(Role::factory()->create(['permissions' => ['sales-invoice' => ['view']]]))->create();
    foreach ([10000, 5000, 20000, 15000] as $amount) {
        BusinessRecord::factory()->posted()->create(['module' => 'sales-invoice', 'created_by' => $user->id, 'total_paise' => $amount, 'record_date' => '2026-12-16']);
    }
    $this->actingAs($user)->getJson(route('dashboard', ['metric' => 'sales', 'period' => 'custom', 'from' => '2026-12-15', 'to' => '2026-12-17']))
        ->assertOk()->assertJsonCount(3, 'series')->assertJsonPath('series.0.value', 0)
        ->assertJsonPath('series.1.value', 500)->assertJsonPath('series.1.open', 100)->assertJsonPath('series.1.high', 200)
        ->assertJsonPath('series.1.low', 50)->assertJsonPath('series.1.close', 150)->assertJsonPath('series.2.value', 0);
});

test('dashboard recent records refresh with filters and longer ranges use monthly buckets', function () {
    $user = User::factory()->for(Role::factory()->create(['permissions' => ['sales-invoice' => ['view']]]))->create();
    BusinessRecord::factory()->posted()->create(['module' => 'sales-invoice', 'name' => 'Earlier invoice', 'created_by' => $user->id, 'total_paise' => 20000, 'record_date' => '2026-01-16']);
    $later = BusinessRecord::factory()->posted()->create(['module' => 'sales-invoice', 'name' => 'Later invoice', 'created_by' => $user->id, 'total_paise' => 30000, 'record_date' => '2026-12-16']);
    $this->actingAs($user)->getJson(route('dashboard', ['metric' => 'sales', 'period' => 'custom', 'from' => '2026-01-01', 'to' => '2026-12-31']))
        ->assertOk()->assertJsonPath('interval', 'Monthly')->assertJsonCount(12, 'series')->assertJsonPath('series.0.value', 200)->assertJsonPath('series.11.value', 300);
    $this->getJson(route('dashboard', ['metric' => 'sales', 'period' => 'custom', 'from' => '2026-12-16', 'to' => '2026-12-16']))
        ->assertOk()->assertJsonCount(1, 'recent')->assertJsonPath('recent.0.name', $later->name)->assertDontSee('Earlier invoice');
});
