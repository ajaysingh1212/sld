<?php

use App\BiharTerritories;
use App\Models\Activation;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\InvoicePayment;
use App\Models\Role;
use App\Models\StockUnit;
use App\Models\User;

/** @return array{admin: User, activation: Activation, group: BusinessRecord, invoice: Invoice, free: StockUnit} */
function territoryScenario(): array
{
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $group = BusinessRecord::factory()->create(['module' => 'party-groups', 'name' => 'BR01']);
    $activation = Activation::factory()->create(['activation_date' => '2026-12-16']);
    $activation->party->update(['party_group_id' => $group->id, 'district' => 'Gaya']);
    $activation->stockUnit->update(['received_on' => '2026-12-15']);
    $free = StockUnit::factory()->create(['holder_party_id' => $activation->party_id, 'item_id' => $activation->stockUnit->item_id, 'received_on' => '2026-12-16', 'serial_number' => 'FREE-ELECTRIC']);
    StockUnit::factory()->create(['holder_party_id' => $activation->party_id, 'item_type' => 'fuel', 'received_on' => '2026-12-16']);
    StockUnit::factory()->create(['holder_party_id' => $activation->party_id, 'status' => 'activated', 'received_on' => '2026-12-16']);
    $invoice = Invoice::factory()->create(['kind' => 'sale', 'party_id' => $activation->party_id, 'created_by' => $admin->id, 'total_paise' => 100001, 'paid_paise' => 40000, 'returned_paise' => 10000, 'invoice_date' => '2026-12-14']);
    InvoiceLine::factory()->create(['invoice_id' => $invoice->id, 'item_id' => $free->item_id, 'item_type' => 'electric']);
    InvoicePayment::factory()->create(['invoice_id' => $invoice->id, 'amount_paise' => 40000, 'payment_date' => '2026-12-16']);

    return compact('admin', 'activation', 'group', 'invoice', 'free');
}

test('bihar map contains 38 real district paths and normalizes party group codes', function () {
    $map = BiharTerritories::map();
    expect($map['districts'])->toHaveCount(38)
        ->and(collect($map['districts'])->pluck('code')->unique())->toHaveCount(38)
        ->and(BiharTerritories::code('BR-01 Patna'))->toBe('BR01')
        ->and(BiharTerritories::code('Patna', 'br 1'))->toBe('BR01')
        ->and(BiharTerritories::code('General group'))->toBeNull();
    foreach ($map['districts'] as $district) {
        expect($district['path'])->toStartWith('M')->and($district['x'])->toBeGreaterThan(0)->and($district['y'])->toBeGreaterThan(0);
    }
});

test('map counts parties by their rto group rather than address district and preserves unmapped parties', function () {
    $s = territoryScenario();
    $otherGroup = BusinessRecord::factory()->create(['module' => 'party-groups', 'name' => 'BR-01 Patna']);
    $second = BusinessRecord::factory()->create(['module' => 'parties']);
    $second->partyProfile->update(['party_group_id' => $otherGroup->id]);
    BusinessRecord::factory()->create(['module' => 'parties']);
    $this->actingAs($s['admin'])->getJson(route('dashboard'))->assertOk()
        ->assertJsonPath('territories.counts.BR01', 2)->assertJsonPath('territories.counts.BR02', 0)->assertJsonPath('territories.unmapped', 1);
    $this->getJson(route('dashboard.territory', ['rto' => 'BR01']))->assertOk()->assertJsonPath('partyTotal', 2);
});

test('territory details show held stock activations receipts sales and exact dues after returns', function () {
    $s = territoryScenario();
    $response = $this->actingAs($s['admin'])->getJson(route('dashboard.territory', ['rto' => 'BR01']))
        ->assertOk()->assertJsonPath('partyTotal', 1)->assertJsonPath('total', 3)->assertJsonCount(3, 'rows')
        ->assertJsonPath('parties.0.stats.stocks', 3)->assertJsonPath('parties.0.stats.activations', 1)
        ->assertJsonPath('parties.0.stats.sales', 1000.01)->assertJsonPath('parties.0.stats.payments', 400)->assertJsonPath('parties.0.stats.dues', 500.01);
    expect(collect($response->json('rows'))->pluck('status'))->toContain('Reserved');
    foreach (['sales' => 1000.01, 'payments' => 400, 'dues' => 500.01, 'activations' => 1] as $metric => $total) {
        $response = $this->getJson(route('dashboard.territory', ['rto' => 'BR01', 'territory_metric' => $metric]))->assertOk();
        expect(collect($response->json('series'))->sum('value'))->toEqual($total);
    }
});

test('territory filters combine party item type serial status and independent activity dates', function () {
    $s = territoryScenario();
    $filters = ['rto' => 'BR01', 'party_id' => $s['activation']->party_id, 'item_id' => $s['free']->item_id, 'item_type' => 'electric', 'serial' => 'FREE-ELECTRIC'];
    $this->actingAs($s['admin'])->getJson(route('dashboard.territory', $filters))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.reference', 'FREE-ELECTRIC');
    $this->getJson(route('dashboard.territory', ['rto' => 'BR01', 'stock_status' => 'all']))->assertOk()->assertJsonPath('total', 4);
    $this->getJson(route('dashboard.territory', ['rto' => 'BR01', 'activation_status' => 'active', 'territory_metric' => 'activations']))->assertOk()->assertJsonPath('total', 0);
    $range = ['rto' => 'BR01', 'period' => 'custom', 'from' => '2026-12-16', 'to' => '2026-12-16'];
    $response = $this->getJson(route('dashboard.territory', $range))->assertOk();
    $cards = collect($response->json('cards'))->keyBy('key');
    expect($cards['sales']['value'])->toEqual(0)->and($cards['payments']['value'])->toEqual(400)->and($cards['stocks']['value'])->toEqual(2);
    $this->getJson(route('dashboard.territory', ['rto' => 'BR01', 'payment_status' => 'settled', 'territory_metric' => 'sales']))->assertOk()->assertJsonPath('total', 0);
});

test('territory endpoints isolate private parties and do not expose disallowed module metrics', function () {
    $s = territoryScenario();
    $other = Activation::factory()->create();
    $other->party->update(['party_group_id' => $s['group']->id]);
    $owner = $s['activation']->party->user;
    $response = $this->actingAs($owner)->getJson(route('dashboard.territory', ['rto' => 'BR01']))->assertOk()->assertJsonPath('partyTotal', 1)
        ->assertJsonPath('parties.0.id', $s['activation']->party_id)->assertDontSee($other->party->name);
    $cards = collect($response->json('cards'))->keyBy('key');
    expect($cards['sales']['value'])->toBeNull()->and($cards['payments']['value'])->toBeNull()->and($cards['dues']['value'])->toBeNull()->and($cards['stocks']['value'])->toBeNull();
    $this->getJson(route('dashboard.territory', ['rto' => 'BR01', 'territory_metric' => 'activations', 'party_id' => $other->party_id]))->assertOk()->assertJsonPath('total', 0)->assertJsonPath('partyTotal', 0);
    $this->actingAs(User::factory()->create())->getJson(route('dashboard.territory', ['rto' => 'BR01']))->assertOk()->assertJsonPath('partyTotal', 0);
});

test('territory endpoint validates filters and requires authentication', function () {
    $this->getJson(route('dashboard.territory', ['rto' => 'BR01']))->assertUnauthorized();
    $this->actingAs(User::factory()->create())->getJson(route('dashboard.territory', ['rto' => 'BR99', 'territory_metric' => 'unknown', 'stock_status' => 'wrong']))
        ->assertUnprocessable()->assertJsonValidationErrors(['rto', 'territory_metric', 'stock_status']);
});

test('territory dues include signed opening balances and keep credit charts meaningful', function () {
    $s = territoryScenario();
    $s['activation']->party->update(['opening_balance_paise' => 25000, 'opening_balance_type' => 'receivable', 'opening_balance_date' => '2026-12-01']);
    $response = $this->actingAs($s['admin'])->getJson(route('dashboard.territory', ['rto' => 'BR01', 'territory_metric' => 'dues']))
        ->assertOk()->assertJsonPath('parties.0.stats.dues', 750.01)->assertJsonPath('total', 2);
    expect(collect($response->json('series'))->sum('value'))->toEqual(750.01);
    $s['activation']->party->update(['opening_balance_paise' => 80000, 'opening_balance_type' => 'payable']);
    $response = $this->getJson(route('dashboard.territory', ['rto' => 'BR01', 'territory_metric' => 'dues']))
        ->assertOk()->assertJsonPath('parties.0.stats.dues', -299.99);
    expect(collect($response->json('distribution'))->keyBy('label')['Credit (absolute)']['value'])->toEqual(800);
    $this->getJson(route('dashboard.territory', ['rto' => 'BR01', 'territory_metric' => 'dues', 'item_id' => $s['free']->item_id]))
        ->assertOk()->assertJsonPath('parties.0.stats.dues', 500.01)->assertJsonPath('total', 1);
});

test('territory party and stock pagination are independent and never truncate aggregate totals', function () {
    $s = territoryScenario();
    BusinessRecord::factory()->count(8)->create(['module' => 'parties'])->each(fn (BusinessRecord $record) => $record->partyProfile->update(['party_group_id' => $s['group']->id]));
    StockUnit::factory()->count(12)->create(['holder_party_id' => $s['activation']->party_id]);
    $this->actingAs($s['admin'])->getJson(route('dashboard.territory', ['rto' => 'BR01']))->assertOk()
        ->assertJsonPath('partyTotal', 9)->assertJsonCount(8, 'parties')->assertJsonPath('total', 15)->assertJsonCount(12, 'rows');
    $this->getJson(route('dashboard.territory', ['rto' => 'BR01', 'page' => 2, 'party_page' => 2]))->assertOk()
        ->assertJsonCount(1, 'parties')->assertJsonCount(3, 'rows')->assertJsonPath('partyPage', 2)->assertJsonPath('page', 2);
});
