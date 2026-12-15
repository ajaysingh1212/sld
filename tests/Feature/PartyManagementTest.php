<?php

use App\BiharLocations;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Party;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $this->buyerData = ['name' => 'Patna Auto Solutions', 'type' => 'buyer', 'state' => 'Bihar', 'gst_registration' => 'unregistered', 'opening_balance_type' => 'receivable'];
});

test('buyer only needs essentials and ignores forged login details', function () {
    $this->actingAs($this->admin)->post(route('parties.store'), $this->buyerData + [
        'role_id' => $this->admin->role_id, 'email' => 'buyer@example.test', 'password' => 'password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('workspace.index', 'parties'));

    $party = Party::query()->sole();
    expect($party->type)->toBe('buyer')->and($party->user_id)->toBeNull()
        ->and($party->record->name)->toBe('Patna Auto Solutions');
    $this->assertDatabaseMissing('users', ['email' => 'buyer@example.test']);
});

test('new buyers and role parties receive automatic party codes', function (string $type) {
    $data = array_replace($this->buyerData, ['type' => $type, 'reference' => 'MANUAL-CODE']);
    if ($type === 'party') {
        $data += ['role_id' => Role::factory()->create()->id, 'email' => 'coded@example.test', 'password' => 'password', 'password_confirmation' => 'password'];
    }

    $this->actingAs($this->admin)->post(route('parties.store'), $data)->assertSessionHasNoErrors();

    $party = Party::query()->sole();
    expect($party->reference)->toMatch('/^ET-[A-Z]{5}[0-9]{5}$/')
        ->and($party->record->reference)->toBe($party->reference);
})->with(['buyer', 'party']);

test('party code remains unchanged when editing and cannot be manually replaced', function () {
    $this->actingAs($this->admin)->post(route('parties.store'), $this->buyerData)->assertSessionHasNoErrors();
    $party = Party::query()->sole();
    $originalCode = $party->reference;

    $this->put(route('parties.update', $party->business_record_id), array_replace($this->buyerData, [
        'name' => 'Renamed buyer', 'reference' => 'ET-AAAAA00000',
    ]))->assertSessionHasNoErrors();

    expect($party->fresh()->reference)->toBe($originalCode)
        ->and($party->fresh()->record->reference)->toBe($originalCode);
    $this->post(route('parties.store'), $this->buyerData)->assertSessionHasNoErrors();
    expect(Party::query()->pluck('reference')->unique())->toHaveCount(2);
});

test('role party creates a hashed login account that uses its assigned permissions', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view']]]);
    $this->actingAs($this->admin)->post(route('parties.store'), array_replace($this->buyerData, [
        'type' => 'party', 'role_id' => $role->id, 'email' => 'partner@example.test',
        'password' => 'PartnerPass123', 'password_confirmation' => 'PartnerPass123',
    ]))->assertSessionHasNoErrors();
    $party = Party::query()->sole();
    expect(Hash::check('PartnerPass123', $party->user->password))->toBeTrue();
    expect($party->user->role_id)->toBe($role->id);
    expect(Activity::query()->sole()->after)->not->toHaveKeys(['password', 'password_confirmation']);

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => 'partner@example.test', 'password' => 'PartnerPass123'])->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($party->user);
    $this->get(route('workspace.index', 'items'))->assertOk();
    $this->get(route('workspace.index', 'parties'))->assertForbidden();
});

test('party requires a valid role unique email and confirmed password', function () {
    $this->actingAs($this->admin)->post(route('parties.store'), array_replace($this->buyerData, ['type' => 'party']))
        ->assertSessionHasErrors(['role_id', 'email', 'password']);
    $this->post(route('parties.store'), array_replace($this->buyerData, [
        'type' => 'party', 'role_id' => $this->admin->role_id, 'email' => $this->admin->email,
        'password' => 'password', 'password_confirmation' => 'different',
    ]))->assertSessionHasErrors(['role_id', 'email', 'password']);
    $this->assertDatabaseCount('parties', 0);
});

test('ordinary creators cannot grant permissions they do not have', function () {
    $creatorRole = Role::factory()->create(['permissions' => ['parties' => ['create']]]);
    $creator = User::factory()->for($creatorRole)->create();
    $powerfulRole = Role::factory()->create(['permissions' => ['items' => ['delete']]]);

    $this->actingAs($creator)->post(route('parties.store'), array_replace($this->buyerData, [
        'type' => 'party', 'role_id' => $powerfulRole->id, 'email' => 'forged@example.test',
        'password' => 'password', 'password_confirmation' => 'password',
    ]))->assertForbidden();
    $this->assertDatabaseMissing('users', ['email' => 'forged@example.test']);
    $this->assertDatabaseCount('parties', 0);
});

test('buyer can become a party and later change credentials without replacing its identity', function () {
    $party = Party::factory()->create();
    $role = Role::factory()->create();
    $data = array_replace($this->buyerData, ['type' => 'party', 'role_id' => $role->id, 'email' => 'convert@example.test', 'password' => 'password', 'password_confirmation' => 'password']);
    $this->actingAs($this->admin)->put(route('parties.update', $party->business_record_id), $data)->assertSessionHasNoErrors();
    $userId = $party->fresh()->user_id;
    unset($data['password'], $data['password_confirmation']);
    $data['email'] = 'updated@example.test';
    $data['name'] = 'Updated partner';
    $this->put(route('parties.update', $party->business_record_id), $data)->assertSessionHasNoErrors();
    expect($party->fresh()->user_id)->toBe($userId);
    expect($party->fresh()->user->email)->toBe('updated@example.test');
    expect($party->fresh()->record->name)->toBe('Updated partner');
});

test('accounting details retain exact paise and balance direction', function () {
    $this->actingAs($this->admin)->post(route('parties.store'), array_replace($this->buyerData, [
        'opening_balance' => '1234.56', 'opening_balance_type' => 'payable', 'opening_balance_date' => '2026-12-01',
        'credit_limit' => '25000.99', 'credit_days' => 30, 'account_number' => '00123456789', 'ifsc' => 'sbin0001234',
    ]))->assertSessionHasNoErrors();
    $party = Party::query()->sole();
    expect($party->opening_balance_paise)->toBe(123456)->and($party->opening_balance_type)->toBe('payable')
        ->and($party->credit_limit_paise)->toBe(2500099)->and($party->account_number)->toBe('00123456789')->and($party->ifsc)->toBe('SBIN0001234');
});

test('invalid accounting tax and district city combinations are rejected', function () {
    $this->actingAs($this->admin)->post(route('parties.store'), array_replace($this->buyerData, [
        'district' => 'Patna', 'city' => 'Not a Bihar city', 'opening_balance' => '-1',
        'gst_registration' => 'regular', 'gstin' => '', 'ifsc' => 'INVALID',
    ]))->assertSessionHasErrors(['city', 'opening_balance', 'gstin', 'ifsc']);
    $this->post(route('parties.store'), $this->buyerData + ['opening_balance' => 50])->assertSessionHasErrors('opening_balance_date');
    $this->assertDatabaseCount('parties', 0);
});

test('bihar dropdown contains all districts and only cities belonging to selected district', function () {
    expect(BiharLocations::districts())->toHaveCount(38);
    $this->actingAs($this->admin)->getJson(route('parties.locations', ['district' => 'Patna']))
        ->assertOk()->assertJsonFragment(['Patna'])->assertJsonFragment(['Danapur'])->assertJsonFragment(['Phulwari Sharif']);
    $this->post(route('parties.store'), $this->buyerData + ['district' => 'Patna', 'city' => 'Patna'])->assertSessionHasNoErrors();
    $this->getJson(route('parties.locations', ['district' => 'Invalid']))->assertUnprocessable();
});

test('registered parties accept a Bihar GSTIN and normalize tax identifiers', function () {
    $this->actingAs($this->admin)->post(route('parties.store'), array_replace($this->buyerData, [
        'gst_registration' => 'regular', 'gstin' => '10abcde1234f1z5', 'pan' => 'abcde1234f',
    ]))->assertSessionHasNoErrors();
    expect(Party::query()->sole()->gstin)->toBe('10ABCDE1234F1Z5');
});

test('group filter balance filter and search apply together with visibility', function () {
    $group = BusinessRecord::factory()->create(['module' => 'party-groups']);
    $party = Party::factory()->create(['name' => 'Matching Patna Buyer', 'party_group_id' => $group->id, 'opening_balance_paise' => 5000]);
    $other = Party::factory()->create(['name' => 'Excluded Buyer']);
    $this->actingAs($this->admin)->get(route('workspace.index', ['module' => 'parties', 'party_group_id' => $group->id, 'balance' => 'receivable', 'search' => 'Patna']))
        ->assertOk()->assertSee($party->name)->assertDontSee($other->name)->assertSee('50.00');
});

test('private parties and inaccessible party groups cannot be selected by another user', function () {
    $role = Role::factory()->create(['permissions' => ['parties' => ['view', 'create', 'edit']]]);
    $user = User::factory()->for($role)->create();
    $party = Party::factory()->create(['name' => 'Private secret party']);
    $group = BusinessRecord::factory()->create(['module' => 'party-groups']);
    $this->actingAs($user)->get(route('workspace.index', 'parties'))->assertOk()->assertDontSee($party->name);
    $this->get(route('parties.edit', $party->business_record_id))->assertNotFound();
    $this->post(route('parties.store'), $this->buyerData + ['party_group_id' => $group->id])->assertForbidden();
});

test('sharing groups and party groups remain separate and enforce membership', function () {
    $role = Role::factory()->create(['permissions' => ['parties' => ['create']]]);
    $user = User::factory()->for($role)->create();
    $group = UserGroup::factory()->create();
    $this->actingAs($user)->post(route('parties.store'), $this->buyerData + ['user_group_id' => $group->id])->assertForbidden();
    $group->members()->attach($user);
    $this->post(route('parties.store'), $this->buyerData + ['user_group_id' => $group->id])->assertSessionHasNoErrors();
    expect(Party::query()->sole()->record->user_group_id)->toBe($group->id);
});

test('referenced party groups and parties preserve transaction history', function () {
    $group = BusinessRecord::factory()->create(['module' => 'party-groups']);
    $party = Party::factory()->create(['party_group_id' => $group->id]);
    BusinessRecord::factory()->create(['module' => 'sales-invoice', 'party_id' => $party->business_record_id]);
    $this->actingAs($this->admin)->delete(route('parties.destroy', $party->business_record_id))->assertSessionHasErrors('record');
    $this->delete(route('workspace.destroy', ['party-groups', $group->id]))->assertSessionHasErrors('record');
    expect($party->fresh()->deleted_at)->toBeNull();
});

test('unused buyers can be deleted with their transaction master and audit history', function () {
    $party = Party::factory()->create();
    $this->actingAs($this->admin)->delete(route('parties.destroy', $party->business_record_id))->assertSessionHasNoErrors();
    $this->assertSoftDeleted($party);
    $this->assertSoftDeleted('business_records', ['id' => $party->business_record_id]);
    $this->assertDatabaseHas('activities', ['subject_type' => Party::class, 'subject_id' => $party->id, 'action' => 'Deleted']);
});

test('linked accounts cannot be silently removed by converting or deleting the party', function () {
    $account = User::factory()->for(Role::factory())->create();
    $party = Party::factory()->create(['type' => 'party', 'user_id' => $account->id]);
    $this->actingAs($this->admin)->put(route('parties.update', $party->business_record_id), $this->buyerData)->assertSessionHasErrors('type');
    $this->delete(route('parties.destroy', $party->business_record_id))->assertSessionHasErrors('record');
    expect($party->fresh()->type)->toBe('party');
    $this->assertModelExists($account);
});

test('party pages render forms profiles and grouped directory', function () {
    $party = Party::factory()->create();
    $this->actingAs($this->admin)->get(route('workspace.create', 'parties'))->assertOk()->assertSee('The person behind the business')->assertSee('Opening balance');
    $this->get(route('workspace.index', 'parties'))->assertOk()->assertSee('Ungrouped');
    $this->get(route('parties.show', $party->business_record_id))->assertOk()->assertSee('Address &amp; tax', false)->assertDontSee('Login access');
});

test('additional contacts are saved displayed and available for editing', function (string $type) {
    $contacts = [
        ['role' => 'Manager', 'name' => 'Amit Kumar', 'phone' => '+91 9876543210'],
        ['role' => 'Accountant', 'name' => 'Neha Singh', 'phone' => '09876543210'],
    ];
    $data = array_replace($this->buyerData, ['type' => $type, 'contacts' => $contacts]);
    if ($type === 'party') {
        $data += ['role_id' => Role::factory()->create()->id, 'email' => 'contacts@example.test', 'password' => 'password', 'password_confirmation' => 'password'];
    }

    $this->actingAs($this->admin)->post(route('parties.store'), $data)->assertSessionHasNoErrors();

    $party = Party::query()->sole();
    expect($party->contacts)->toBe($contacts);
    $this->get(route('parties.show', $party->business_record_id))->assertOk()->assertSee('Additional contacts')
        ->assertSee('Manager')->assertSee('Amit Kumar')->assertSee('+91 9876543210')
        ->assertSee('Accountant')->assertSee('Neha Singh')->assertSee('09876543210');
    $this->get(route('parties.edit', $party->business_record_id))->assertOk()
        ->assertViewHas('party', fn (Party $party): bool => $party->contacts === $contacts)->assertSee('Add contact');
})->with(['buyer', 'party']);

test('editing contacts replaces removed entries and permits removing every contact', function () {
    $party = Party::factory()->create(['contacts' => [
        ['role' => 'Manager', 'name' => 'Old Contact', 'phone' => '9876543210'],
        ['role' => 'Accountant', 'name' => 'Removed Contact', 'phone' => '9876543211'],
    ]]);
    $contacts = [['role' => 'Owner', 'name' => 'Updated Contact', 'phone' => '09876543212']];

    $this->actingAs($this->admin)->put(route('parties.update', $party->business_record_id), $this->buyerData + ['contacts' => $contacts])->assertSessionHasNoErrors();
    expect($party->fresh()->contacts)->toBe($contacts);
    $this->get(route('parties.show', $party->business_record_id))->assertOk()->assertSee('Updated Contact')->assertDontSee('Removed Contact');

    $this->put(route('parties.update', $party->business_record_id), $this->buyerData)->assertSessionHasNoErrors();
    expect($party->fresh()->contacts)->toBe([]);
    $this->get(route('parties.show', $party->business_record_id))->assertOk()->assertDontSee('Additional contacts');
});

test('incomplete contacts and invalid numbers prevent saving and retain entered rows', function () {
    $contacts = [
        ['role' => 'Manager', 'name' => 'Valid Contact', 'phone' => '9876543210'],
        ['role' => '', 'name' => '', 'phone' => 'invalid'],
    ];
    $this->actingAs($this->admin)->from(route('parties.create'))->post(route('parties.store'), $this->buyerData + ['contacts' => $contacts])
        ->assertSessionHasErrors(['contacts.1.role', 'contacts.1.name', 'contacts.1.phone'])
        ->assertSessionHasInput('contacts', $contacts);
    $this->get(route('parties.create'))->assertOk()->assertSee('Valid Contact');
    $this->assertDatabaseCount('parties', 0);
});

test('malformed contacts cannot be saved', function (mixed $contacts, string $error) {
    $this->actingAs($this->admin)->post(route('parties.store'), $this->buyerData + ['contacts' => $contacts])->assertSessionHasErrors($error);
    $this->assertDatabaseCount('parties', 0);
})->with([
    'not an array' => ['invalid', 'contacts'],
    'not a contact' => [['invalid'], 'contacts.0'],
    'unexpected fields' => [[['role' => 'Manager', 'name' => 'Amit', 'phone' => '9876543210', 'user_id' => 1]], 'contacts.0'],
]);
