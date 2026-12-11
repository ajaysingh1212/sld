<?php

use App\Models\Activation;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeTime();
    Storage::fake('local');
});

/** @return array<string, mixed> */
function activationScenario(): array
{
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $admin->forceFill(['company_profile' => ['name' => 'SLD Test Devices', 'address' => 'Patna, Bihar', 'phone' => '9000000000', 'theme' => '#34554f']])->save();
    $role = Role::factory()->create(['name' => 'Fitting dealer', 'permissions' => []]);
    $user = User::factory()->for($role)->create();
    $partyRecord = BusinessRecord::factory()->create(['module' => 'parties', 'name' => 'Bihar Fitting Centre', 'created_by' => $admin->id, 'updated_by' => $admin->id]);
    $party = $partyRecord->partyProfile;
    $party->update(['user_id' => $user->id, 'type' => 'party', 'phone' => '9876500000', 'state' => 'Bihar', 'district' => 'Patna', 'city' => 'Patna', 'address_line_1' => 'Exhibition Road']);
    $item = BusinessRecord::factory()->create(['module' => 'items', 'name' => 'SLD Fuel Test', 'created_by' => $admin->id, 'updated_by' => $admin->id]);
    $source = BusinessRecord::factory()->posted()->create(['module' => 'opening-stock', 'created_by' => $user->id, 'updated_by' => $user->id, 'item_id' => $item->id, 'quantity' => 2]);
    $units = StockUnit::factory()->count(2)->sequence(
        ['serial_number' => 'ACT-DEVICE-001', 'rto_serial_number' => 'ACT-RTO-001'],
        ['serial_number' => 'ACT-DEVICE-002', 'rto_serial_number' => 'ACT-RTO-002']
    )->create(['item_id' => $item->id, 'source_record_id' => $source->id, 'holder_party_id' => $partyRecord->id, 'item_type' => 'fuel']);
    foreach ($units as $unit) {
        StockMovement::factory()->create(['business_record_id' => $source->id, 'stock_unit_id' => $unit->id, 'holder_party_id' => $partyRecord->id, 'direction' => 1, 'cost_paise' => $unit->cost_paise]);
    }
    $input = ['submission_token' => (string) Str::uuid(), 'stock_unit_id' => $units[0]->id,
        'activation_date' => '2024-02-29', 'customer_name' => 'Ravi Kumar', 'customer_phone' => '9876543210',
        'vehicle_registration' => 'br01 ab1234', 'state' => 'Bihar', 'district' => 'Patna', 'city' => 'Patna',
        'full_address' => 'Customer Street, Patna', 'pincode' => '800001',
        'documents' => ['rc' => UploadedFile::fake()->create('vehicle-rc.pdf', 12, 'application/pdf')]];

    return compact('admin', 'role', 'user', 'partyRecord', 'party', 'item', 'units', 'input');
}

/** @param array<string,mixed> $scenario
 * @return array<string,mixed> */
function adminActivationInput(array $scenario): array
{
    return $scenario['input'] + ['role_id' => $scenario['role']->id, 'party_id' => $scenario['partyRecord']->id];
}

test('administrators select a role party and owned serial then activate with a certificate and one stock issue', function (string $systemKey) {
    $s = activationScenario();
    if ($systemKey === 'admin') {
        $s['admin'] = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    }
    $this->actingAs($s['admin'])->get(route('activations.create'))->assertOk()->assertSee('Device & fitting')->assertSee('Vehicle RC');
    $this->getJson(route('activations.parties', ['role_id' => $s['role']->id]))->assertOk()->assertJsonFragment(['id' => $s['partyRecord']->id, 'name' => 'Bihar Fitting Centre']);
    $options = ['role_id' => $s['role']->id, 'party_id' => $s['partyRecord']->id];
    $this->getJson(route('activations.serials', $options))->assertOk()->assertJsonPath('count', 2)->assertJsonFragment(['serial_number' => 'ACT-DEVICE-001', 'rto_serial_number' => 'ACT-RTO-001']);
    $this->getJson(route('activations.serials', $options + ['verify_id' => $s['units'][0]->id]))->assertOk()->assertJsonPath('id', $s['units'][0]->id);
    $this->post(route('activations.store'), adminActivationInput($s))->assertSessionHasNoErrors()->assertRedirect();
    $activation = Activation::query()->sole();
    expect($activation->status)->toBe('active');
    expect($activation->expires_on->toDateString())->toBe('2025-02-28');
    expect($activation->vehicle_registration)->toBe('BR01AB1234');
    expect($s['units'][0]->fresh()->status)->toBe('activated');
    expect($s['units'][1]->fresh()->status)->toBe('in_stock');
    $this->assertDatabaseHas('stock_movements', ['business_record_id' => $activation->stock_record_id, 'stock_unit_id' => $s['units'][0]->id, 'direction' => -1, 'holder_party_id' => $s['partyRecord']->id]);
    $this->get(route('activations.certificate', $activation->id))->assertOk()->assertSee('SLD Test Devices')->assertSee('Ravi Kumar')
        ->assertSee('Bihar Fitting Centre')->assertSee('ACT-DEVICE-001')->assertSee('ACT-RTO-001')->assertSee('28 Feb 2025');
    $this->get(route('activations.show', $activation->id))->assertOk()->assertSee('Activity history')->assertSee('Activation approved');
})->with(['super-admin', 'admin']);

test('every linked non administrator can request without a grant but cannot approve or edit even with all grants', function () {
    $s = activationScenario();
    $this->actingAs($s['user'])->get(route('activations.create'))->assertOk()->assertSee('ACTIVATING FROM YOUR STOCK')->assertDontSee('name="role_id"', false)->assertDontSee('name="party_id"', false);
    $this->post(route('activations.store'), $s['input'] + ['status' => 'active', 'reviewed_by' => $s['user']->id])->assertSessionHasNoErrors();
    $activation = Activation::query()->sole();
    expect($activation->status)->toBe('pending');
    expect($s['units'][0]->fresh()->status)->toBe('in_stock');
    expect(StockUnit::query()->available()->where('holder_party_id', $s['partyRecord']->id)->count())->toBe(1);
    $this->get(route('activations.index'))->assertOk()->assertSee('Pending')->assertSee($activation->number);
    $this->get(route('activations.certificate', $activation->id))->assertForbidden();
    $this->get(route('activations.report'))->assertForbidden();
    $s['role']->update(['permissions' => ['activation' => ['view', 'create', 'edit', 'delete'], 'activation-report' => ['view']]]);
    $this->actingAs($s['user']->fresh());
    $this->post(route('activations.review', [$activation->id, 'approve']), ['revision' => 1])->assertForbidden();
    $this->get(route('activations.edit', $activation->id))->assertForbidden();
    $this->put(route('activations.update', $activation->id), array_replace($s['input'], ['revision' => 1]))->assertForbidden();
    $this->getJson(route('activations.parties', ['role_id' => $s['role']->id]))->assertForbidden();
    expect($activation->fresh()->status)->toBe('pending');
});

test('approval is idempotent and only the selected party loses stock after review', function () {
    $s = activationScenario();
    $this->actingAs($s['user'])->post(route('activations.store'), $s['input'])->assertSessionHasNoErrors();
    $activation = Activation::query()->sole();
    $this->actingAs($s['admin']);
    $url = route('activations.review', [$activation->id, 'approve']);
    $this->post($url, ['revision' => 1])->assertSessionHasNoErrors();
    $this->post($url, ['revision' => 1])->assertSessionHasNoErrors();
    expect(StockMovement::query()->where('direction', -1)->count())->toBe(1);
    expect($activation->fresh()->reviewed_by)->toBe($s['admin']->id);
    expect($activation->fresh()->status)->toBe('active');
    $this->actingAs($s['user'])->get(route('activations.certificate', $activation->id))->assertOk()->assertSee('BR01AB1234');
    $this->getJson(route('activations.serials'))->assertOk()->assertJsonPath('count', 1)->assertJsonMissing(['serial_number' => 'ACT-DEVICE-001']);
});

test('serial ownership role mismatches and duplicate claims fail without creating records or files', function () {
    $s = activationScenario();
    $other = User::factory()->for($s['role'])->create();
    $record = BusinessRecord::factory()->create(['module' => 'parties']);
    $record->partyProfile->update(['user_id' => $other->id]);
    $s['units'][1]->update(['holder_party_id' => $record->id]);
    $this->actingAs($s['user'])->post(route('activations.store'), array_replace($s['input'], ['stock_unit_id' => $s['units'][1]->id]))->assertSessionHasErrors('stock_unit_id');
    $this->getJson(route('activations.serials', ['party_id' => $record->id]))->assertForbidden();
    $this->getJson(route('activations.serials', ['verify_id' => $s['units'][1]->id]))->assertNotFound();
    $this->actingAs($s['admin'])->post(route('activations.store'), array_replace(adminActivationInput($s), ['role_id' => $s['admin']->role_id]))->assertSessionHasErrors('party_id');
    $this->assertDatabaseCount('activations', 0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
    $this->actingAs($s['user'])->post(route('activations.store'), $s['input'])->assertSessionHasNoErrors();
    $this->post(route('activations.store'), $s['input'])->assertSessionHasNoErrors();
    $this->post(route('activations.store'), array_replace($s['input'], ['submission_token' => (string) Str::uuid()]))->assertSessionHasErrors('stock_unit_id');
    $this->assertDatabaseCount('activations', 1);
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
});

test('pending serial reservations block sales and disappear from all outgoing serial options', function () {
    $s = activationScenario();
    $s['role']->update(['permissions' => ['sales-invoice' => ['create'], 'special-stocks-out' => ['create'], 'items' => ['view']]]);
    $this->actingAs($s['user']->fresh())->post(route('activations.store'), $s['input'])->assertSessionHasNoErrors();
    $customer = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $s['user']->id, 'updated_by' => $s['user']->id]);
    $input = ['submission_token' => (string) Str::uuid(), 'party_id' => $customer->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit',
        'lines' => [['item_id' => $s['item']->id, 'item_type' => 'fuel', 'quantity' => 1, 'stock_unit_ids' => [$s['units'][0]->id], 'gst_price' => 1000, 'cash_price' => 0, 'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0]]];
    $this->post(route('invoices.store', ['module' => 'sales-invoice']), $input)->assertSessionHasErrors('lines.0.stock_unit_ids');
    $this->assertDatabaseCount('invoices', 0);
    $this->getJson(route('invoices.serials', ['record' => $s['item']->id, 'item_type' => 'fuel']))->assertOk()->assertJsonCount(1)->assertJsonMissing(['serial_number' => 'ACT-DEVICE-001']);
    expect($s['units'][0]->fresh()->holder_party_id)->toBe($s['partyRecord']->id);
    expect($s['units'][0]->fresh()->status)->toBe('in_stock');
});

test('review rechecks current stock ownership and RC availability before changing stock', function () {
    $s = activationScenario();
    $this->actingAs($s['user'])->post(route('activations.store'), $s['input'])->assertSessionHasNoErrors();
    $activation = Activation::query()->sole();
    $s['units'][0]->update(['holder_party_id' => null]);
    $this->actingAs($s['admin'])->post(route('activations.review', [$activation->id, 'approve']), ['revision' => 1])->assertSessionHasErrors('stock_unit_id');
    expect($activation->fresh()->status)->toBe('pending');
    expect(StockMovement::query()->where('direction', -1)->count())->toBe(0);
    $s['units'][0]->update(['holder_party_id' => $s['partyRecord']->id]);
    Storage::disk('local')->delete($activation->documents['rc']['path']);
    $this->post(route('activations.review', [$activation->id, 'approve']), ['revision' => 1])->assertSessionHasErrors('documents.rc');
    expect($s['units'][0]->fresh()->status)->toBe('in_stock');
});

test('returning a pending request requires a reason and releases its serial for a new request', function () {
    $s = activationScenario();
    $this->actingAs($s['user'])->post(route('activations.store'), $s['input'])->assertSessionHasNoErrors();
    $activation = Activation::query()->sole();
    $this->actingAs($s['admin'])->post(route('activations.review', [$activation->id, 'reject']), ['revision' => 1])->assertSessionHasErrors('reason');
    $this->post(route('activations.review', [$activation->id, 'reject']), ['revision' => 1, 'reason' => 'RC image is unclear'])->assertSessionHasNoErrors();
    expect($activation->fresh()->claimed_stock_unit_id)->toBeNull();
    expect($activation->fresh()->status)->toBe('rejected');
    expect($s['units'][0]->fresh()->status)->toBe('in_stock');
    $this->actingAs($s['user'])->post(route('activations.store'), array_replace($s['input'], ['submission_token' => (string) Str::uuid()]))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('activations', 2);
    expect(Activation::query()->where('status', 'pending')->sole()->stock_unit_id)->toBe($s['units'][0]->id);
});

test('administrator date edits recompute exactly 365 days retain documents and never issue stock twice', function () {
    $s = activationScenario();
    $this->actingAs($s['admin'])->post(route('activations.store'), adminActivationInput($s))->assertSessionHasNoErrors();
    $activation = Activation::query()->sole();
    $this->get(route('activations.edit', $activation->id))->assertOk()->assertSee('Administrator revision');
    $revision = array_replace($s['input'], ['revision' => $activation->revision, 'activation_date' => '2028-02-29', 'documents' => [],
        'stock_unit_id' => $s['units'][1]->id, 'status' => 'pending', 'expires_on' => '2099-01-01']);
    $this->put(route('activations.update', $activation->id), $revision)->assertSessionHasNoErrors();
    expect($activation->fresh()->expires_on->toDateString())->toBe('2029-02-28');
    expect($activation->fresh()->stock_unit_id)->toBe($s['units'][0]->id);
    expect($activation->fresh()->status)->toBe('active');
    expect($activation->fresh()->documents)->toHaveKey('rc');
    expect(StockMovement::query()->where('direction', -1)->count())->toBe(1);
    $this->put(route('activations.update', $activation->id), $revision)->assertSessionHasErrors('revision');
    $this->get(route('activations.certificate', $activation->id))->assertOk()->assertSee('28 Feb 2029')->assertSee('Upcoming');
    expect(Activity::query()->where('action', 'Activation updated')->count())->toBe(1);
});

test('vehicle RC customer location and file validation reject incomplete or unsafe activation submissions', function () {
    $s = activationScenario();
    $this->actingAs($s['user']);
    $invalid = array_replace($s['input'], ['documents' => [], 'customer_name' => '', 'customer_phone' => '12', 'vehicle_registration' => '', 'full_address' => '', 'city' => 'Delhi']);
    $this->post(route('activations.store'), $invalid)->assertSessionHasErrors(['documents.rc', 'customer_name', 'customer_phone', 'vehicle_registration', 'full_address', 'city']);
    $this->post(route('activations.store'), array_replace($s['input'], ['documents' => ['rc' => UploadedFile::fake()->create('unsafe.svg', 2, 'image/svg+xml')]]))->assertSessionHasErrors('documents.rc');
    $this->post(route('activations.store'), array_replace($s['input'], ['documents' => ['rc' => UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')]]))->assertSessionHasErrors('documents.rc');
    $this->post(route('activations.store'), array_replace($s['input'], ['documents' => ['rc' => $s['input']['documents']['rc'], 'unknown' => $s['input']['documents']['rc']]]))->assertSessionHasErrors('documents');
    $this->assertDatabaseCount('activations', 0);
});

test('activation records private documents and reports stay isolated to their stock owning party', function () {
    $s = activationScenario();
    $this->actingAs($s['admin'])->post(route('activations.store'), adminActivationInput($s))->assertSessionHasNoErrors();
    $activation = Activation::query()->sole();
    $other = User::factory()->for(Role::factory()->create(['permissions' => ['activation' => ['view', 'create'], 'activation-report' => ['view']]]))->create();
    $record = BusinessRecord::factory()->create(['module' => 'parties']);
    $record->partyProfile->update(['user_id' => $other->id]);
    $this->actingAs($other)->get(route('activations.show', $activation->id))->assertNotFound();
    $this->get(route('activations.document', [$activation->id, 'rc']))->assertNotFound();
    $this->get(route('activations.certificate', $activation->id))->assertNotFound();
    $this->get(route('activations.report'))->assertOk()->assertDontSee($activation->number);
    $export = $this->get(route('activations.export'))->assertOk();
    expect($export->streamedContent())->not->toContain($activation->number);
    $s['role']->update(['permissions' => ['activation-report' => ['view']]]);
    $this->actingAs($s['user']->fresh())->get(route('activations.report', ['status' => 'expired']))->assertOk()->assertSee($activation->number);
    $this->get(route('activations.document', [$activation->id, 'rc']))->assertOk()->assertDownload('vehicle-rc.pdf');
    $this->getJson(route('activations.cities', ['district' => 'Patna']))->assertOk()->assertJsonFragment(['Patna']);
});

test('report exports escape spreadsheet formulas and certificates escape customer supplied markup', function () {
    $s = activationScenario();
    $this->actingAs($s['admin'])->post(route('activations.store'), array_replace(adminActivationInput($s), ['customer_name' => '=1+1 <script>alert(1)</script>']))->assertSessionHasNoErrors();
    $activation = Activation::query()->sole();
    $this->get(route('activations.certificate', $activation->id))->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    $response = $this->get(route('activations.export'));
    $response->assertOk()->assertDownload();
    expect($response->streamedContent())->toContain("'=1+1");
    $this->get(route('activations.report', ['sort' => 'status;drop table activations']))->assertSessionHasErrors('sort');
});

test('activation endpoints require sign in and accounts without a linked party cannot request another partys stock', function () {
    $this->get(route('activations.index'))->assertRedirect(route('login'));
    $this->get(route('activations.create'))->assertRedirect(route('login'));
    $this->get(route('activations.serials'))->assertRedirect(route('login'));
    $s = activationScenario();
    $unlinked = User::factory()->for(Role::factory()->create(['permissions' => ['activation' => ['view', 'create']]]))->create();
    $this->actingAs($unlinked)->get(route('activations.create'))->assertForbidden();
    $this->post(route('activations.store'), $s['input'])->assertForbidden();
    $this->getJson(route('activations.serials'))->assertForbidden();
});

test('optional documents are retained privately and rejected activations cannot be turned active by editing', function () {
    $s = activationScenario();
    $input = $s['input'];
    $input['documents']['aadhaar'] = UploadedFile::fake()->createWithContent('identity.pdf', '%PDF-1.4 Identity');
    $this->actingAs($s['user'])->post(route('activations.store'), $input)->assertSessionHasNoErrors();
    $activation = Activation::query()->sole();
    expect($activation->documents)->toHaveKeys(['rc', 'aadhaar']);
    $this->get(route('activations.document', [$activation->id, 'aadhaar']))->assertOk()->assertDownload('identity.pdf');
    $this->actingAs($s['admin'])->post(route('activations.review', [$activation->id, 'reject']), ['revision' => 1, 'reason' => 'Please upload a clearer RC'])->assertSessionHasNoErrors();
    $this->put(route('activations.update', $activation->id), array_replace($s['input'], ['revision' => 2]))->assertForbidden();
    expect($activation->fresh()->status)->toBe('rejected');
    expect(StockMovement::query()->where('direction', -1)->count())->toBe(0);
});

test('activation factory builds a complete party scoped request and its record remains visible to its party', function () {
    $activation = Activation::factory()->create();
    $this->actingAs($activation->party->user)->get(route('activations.show', $activation->id))->assertOk()->assertSee($activation->number);
    expect($activation->expires_on->toDateString())->toBe(today()->addDays(365)->toDateString());
});

test('a linked account without an assigned role gets a clear validation error instead of creating an incomplete activation', function () {
    $s = activationScenario();
    $s['user']->forceFill(['role_id' => null])->save();
    $this->actingAs($s['user']->fresh())->post(route('activations.store'), $s['input'])->assertSessionHasErrors('party_id');
    $this->assertDatabaseCount('activations', 0);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});
