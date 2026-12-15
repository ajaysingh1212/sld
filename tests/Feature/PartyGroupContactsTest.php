<?php

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGroup;

/** @param list<string> $actions */
function partyGroupContactsUser(array $actions = ['view', 'create', 'edit', 'delete']): User
{
    return User::factory()->for(Role::factory()->create(['permissions' => ['party-groups' => $actions]]))->create();
}

/** @return array{name:string, record_date:string, status:string} */
function partyGroupContactsInput(): array
{
    return ['name' => 'Bihar service partners', 'record_date' => today()->toDateString(), 'status' => 'posted'];
}

test('party groups support multiple additional contacts on create edit and view with audit history', function () {
    $actor = partyGroupContactsUser();
    $contacts = [
        ['role' => 'Manager', 'name' => 'Amit Kumar', 'phone' => '+91 9876543210'],
        ['role' => 'Accountant', 'name' => 'Neha Singh', 'phone' => '09876543210'],
    ];
    $this->actingAs($actor)->get(route('workspace.create', 'party-groups'))->assertOk()->assertSee('Additional contacts')->assertSee('Add contact');

    $this->post(route('workspace.store', 'party-groups'), partyGroupContactsInput() + ['contacts' => $contacts])->assertSessionHasNoErrors();
    $record = BusinessRecord::query()->where('module', 'party-groups')->sole();

    expect($record->contacts)->toBe($contacts);
    expect(Activity::query()->where('action', 'Created')->sole()->after['contacts'])->toBe($contacts);
    $this->assertDatabaseCount('parties', 0);
    $this->get(route('workspace.show', ['party-groups', $record->id]))->assertOk()
        ->assertSee('Additional contacts')->assertSee('Manager')->assertSee('Amit Kumar')->assertSee('+91 9876543210')->assertSee('Neha Singh')->assertSee('09876543210');
    $this->get(route('workspace.edit', ['party-groups', $record->id]))->assertOk()
        ->assertViewHas('record', fn (BusinessRecord $record): bool => $record->contacts === $contacts)->assertSee('Add contact');
});

test('editing party group contacts replaces removed rows and permits removing every contact', function () {
    $actor = partyGroupContactsUser();
    $record = BusinessRecord::factory()->create(['module' => 'party-groups', 'created_by' => $actor->id, 'updated_by' => $actor->id, 'contacts' => [
        ['role' => 'Owner', 'name' => 'Old Contact', 'phone' => '9876543210'],
        ['role' => 'Manager', 'name' => 'Removed Contact', 'phone' => '9876543211'],
    ]]);
    $contacts = [['role' => 'Support', 'name' => 'New Contact', 'phone' => '09876543212']];

    $this->actingAs($actor)->put(route('workspace.update', ['party-groups', $record->id]), partyGroupContactsInput() + ['contacts' => $contacts])->assertSessionHasNoErrors();

    expect($record->fresh()->contacts)->toBe($contacts);
    $this->get(route('workspace.show', ['party-groups', $record->id]))->assertOk()->assertSee('New Contact')->assertDontSee('Removed Contact');
    $audit = Activity::query()->where('action', 'Updated')->sole();
    expect($audit->before['contacts'][0]['name'])->toBe('Old Contact');
    expect($audit->after['contacts'])->toBe($contacts);

    $this->put(route('workspace.update', ['party-groups', $record->id]), partyGroupContactsInput())->assertSessionHasNoErrors();
    expect($record->fresh()->contacts)->toBe([]);
    $this->get(route('workspace.show', ['party-groups', $record->id]))->assertOk()->assertDontSee('Additional contacts');
});

test('additional contacts are optional when creating a party group', function () {
    $actor = partyGroupContactsUser();
    $this->actingAs($actor)->post(route('workspace.store', 'party-groups'), partyGroupContactsInput())->assertSessionHasNoErrors();

    $record = BusinessRecord::query()->where('module', 'party-groups')->sole();
    expect($record->contacts)->toBe([]);
    $this->get(route('workspace.show', ['party-groups', $record->id]))->assertOk()->assertDontSee('Additional contacts');
});

test('incomplete party group contacts retain entered rows and do not create records', function () {
    $actor = partyGroupContactsUser();
    $contacts = [
        ['role' => 'Owner', 'name' => 'Entered Contact', 'phone' => '9876543210'],
        ['role' => '', 'name' => '', 'phone' => 'invalid'],
    ];

    $this->actingAs($actor)->from(route('workspace.create', 'party-groups'))
        ->post(route('workspace.store', 'party-groups'), partyGroupContactsInput() + ['contacts' => $contacts])
        ->assertSessionHasErrors(['contacts.1.role', 'contacts.1.name', 'contacts.1.phone'])->assertSessionHasInput('contacts', $contacts);

    $this->get(route('workspace.create', 'party-groups'))->assertOk()->assertSee('Entered Contact');
    $this->assertDatabaseCount('business_records', 0);
    $this->assertDatabaseCount('activities', 0);
});

test('party groups reject malformed contacts and invalid or oversized contact fields', function (mixed $contacts, string $error) {
    $actor = partyGroupContactsUser();
    $this->actingAs($actor)->post(route('workspace.store', 'party-groups'), partyGroupContactsInput() + ['contacts' => $contacts])->assertSessionHasErrors($error);

    $this->assertDatabaseCount('business_records', 0);
})->with([
    'not an array' => ['invalid', 'contacts'],
    'not a row' => [['invalid'], 'contacts.0'],
    'not a list' => [[3 => ['role' => 'Owner', 'name' => 'Amit', 'phone' => '9876543210']], 'contacts'],
    'extra fields' => [[['role' => 'Owner', 'name' => 'Amit', 'phone' => '9876543210', 'user_id' => 1]], 'contacts.0'],
    'short number' => [[['role' => 'Owner', 'name' => 'Amit', 'phone' => '123']], 'contacts.0.phone'],
    'long number' => [[['role' => 'Owner', 'name' => 'Amit', 'phone' => str_repeat('1', 21)]], 'contacts.0.phone'],
    'long role' => [[['role' => str_repeat('A', 181), 'name' => 'Amit', 'phone' => '9876543210']], 'contacts.0.role'],
    'long name' => [[['role' => 'Owner', 'name' => str_repeat('A', 181), 'phone' => '9876543210']], 'contacts.0.name'],
]);

test('private group contacts remain hidden and cannot be modified by another user', function () {
    $owner = partyGroupContactsUser();
    $other = User::factory()->for($owner->role)->create();
    $contacts = [['role' => 'Owner', 'name' => 'Private Contact', 'phone' => '9876543210']];
    $record = BusinessRecord::factory()->create(['module' => 'party-groups', 'created_by' => $owner->id, 'updated_by' => $owner->id, 'contacts' => $contacts]);

    $this->actingAs($other)->get(route('workspace.show', ['party-groups', $record->id]))->assertNotFound();
    $this->get(route('workspace.edit', ['party-groups', $record->id]))->assertNotFound();
    $this->put(route('workspace.update', ['party-groups', $record->id]), partyGroupContactsInput() + ['contacts' => []])->assertNotFound();

    expect($record->fresh()->contacts)->toBe($contacts);
    $this->assertDatabaseCount('activities', 0);
});

test('shared party group contacts follow edit permissions and record the changing member', function () {
    $owner = partyGroupContactsUser();
    $member = User::factory()->for($owner->role)->create();
    $sharingGroup = UserGroup::factory()->create();
    $sharingGroup->members()->attach([$owner->id, $member->id]);
    $record = BusinessRecord::factory()->for($sharingGroup, 'group')->create(['module' => 'party-groups', 'created_by' => $owner->id, 'updated_by' => $owner->id]);
    $contacts = [['role' => 'Owner', 'name' => 'Shared Contact', 'phone' => '9876543210']];

    $this->actingAs($member)->put(route('workspace.update', ['party-groups', $record->id]), partyGroupContactsInput() + ['user_group_id' => $sharingGroup->id, 'contacts' => $contacts])->assertSessionHasNoErrors();
    expect($record->fresh()->created_by)->toBe($owner->id);
    expect($record->fresh()->contacts)->toBe($contacts);
    $this->assertDatabaseHas('activities', ['actor_id' => $member->id, 'action' => 'Updated', 'subject_id' => $record->id]);

    $viewer = partyGroupContactsUser(['view']);
    $sharingGroup->members()->attach($viewer);
    $this->actingAs($viewer)->get(route('workspace.show', ['party-groups', $record->id]))->assertOk()->assertSee('Shared Contact');
    $this->put(route('workspace.update', ['party-groups', $record->id]), partyGroupContactsInput() + ['contacts' => []])->assertForbidden();
    $this->post(route('workspace.store', 'party-groups'), partyGroupContactsInput() + ['contacts' => $contacts])->assertForbidden();
    expect($record->fresh()->contacts)->toBe($contacts);
});

test('administrators can update contacts on another users private party group', function (string $role) {
    $owner = partyGroupContactsUser();
    $admin = User::factory()->for(Role::query()->where('system_key', $role)->sole())->create();
    $record = BusinessRecord::factory()->create(['module' => 'party-groups', 'created_by' => $owner->id, 'updated_by' => $owner->id]);
    $contacts = [['role' => 'Manager', 'name' => 'Admin Update', 'phone' => '9876543210']];

    $this->actingAs($admin)->put(route('workspace.update', ['party-groups', $record->id]), partyGroupContactsInput() + ['contacts' => $contacts])->assertSessionHasNoErrors();

    expect($record->fresh()->contacts)->toBe($contacts);
    expect($record->fresh()->created_by)->toBe($owner->id);
    $this->assertDatabaseHas('activities', ['actor_id' => $admin->id, 'subject_id' => $record->id, 'action' => 'Updated']);
})->with(['admin', 'super-admin']);

test('contact text is escaped on the party group page and requires authentication', function () {
    $owner = partyGroupContactsUser();
    $record = BusinessRecord::factory()->create(['module' => 'party-groups', 'created_by' => $owner->id, 'updated_by' => $owner->id, 'contacts' => [
        ['role' => '<script>role()</script>', 'name' => '<script>contact()</script>', 'phone' => '9876543210'],
    ]]);

    $this->get(route('workspace.show', ['party-groups', $record->id]))->assertRedirect(route('login'));
    $this->actingAs($owner)->get(route('workspace.show', ['party-groups', $record->id]))->assertOk()
        ->assertSee('&lt;script&gt;contact()&lt;/script&gt;', false)->assertDontSee('<script>contact()</script>', false)
        ->assertSee('&lt;script&gt;role()&lt;/script&gt;', false)->assertDontSee('<script>role()</script>', false);
});
