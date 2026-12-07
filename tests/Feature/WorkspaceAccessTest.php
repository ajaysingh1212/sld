<?php

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGroup;
use App\ModuleCatalog;
use Livewire\Livewire;

test('workspace routes require authentication', function () {
    $this->get(route('workspace.index', 'items'))->assertRedirect(route('login'));
    $this->post(route('workspace.store', 'items'), [])->assertRedirect(route('login'));
    $this->get(route('access.index', 'users'))->assertRedirect(route('login'));
});

test('only authorized menus appear in the dashboard', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view']]]);
    $user = User::factory()->for($role)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk()
        ->assertSee(route('workspace.index', 'items'), false)
        ->assertDontSee(route('workspace.index', 'parties'), false)
        ->assertDontSee('team-switcher')
        ->assertDontSee('create-team-modal');
});

test('each action permission is independent', function (string $allowedAction) {
    $role = Role::factory()->create(['permissions' => ['items' => [$allowedAction]]]);
    $user = User::factory()->for($role)->create();

    foreach (['view', 'create', 'edit', 'delete'] as $action) {
        expect($user->hasModulePermission('items', $action))->toBe($allowedAction === $action);
    }
})->with(['view', 'create', 'edit', 'delete']);

test('a user override can deny a role menu completely', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view', 'create', 'edit', 'delete']]]);
    $user = User::factory()->for($role)->create(['permission_overrides' => ['items' => []]]);

    $this->actingAs($user)->get(route('workspace.index', 'items'))->assertForbidden();
    expect($user->canAccessModule('items'))->toBeFalse();
});

test('view only users cannot mutate records by direct requests', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view']]]);
    $user = User::factory()->for($role)->create();
    $record = BusinessRecord::factory()->create(['created_by' => $user->id, 'updated_by' => $user->id]);

    $this->actingAs($user)->get(route('workspace.show', ['items', $record->id]))->assertOk();
    $this->post(route('workspace.store', 'items'), ['name' => 'Blocked'])->assertForbidden();
    $this->put(route('workspace.update', ['items', $record->id]), ['name' => 'Blocked'])->assertForbidden();
    $this->delete(route('workspace.destroy', ['items', $record->id]))->assertForbidden();
    $this->assertDatabaseHas('business_records', ['id' => $record->id, 'name' => $record->name, 'deleted_at' => null]);
    $this->assertDatabaseCount('activities', 0);
});

test('create only users can create without viewing the record list', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['create']]]);
    $user = User::factory()->for($role)->create();

    $this->actingAs($user)->get(route('workspace.index', 'items'))->assertRedirect(route('workspace.create', 'items'));
    $this->get(route('workspace.create', 'items'))->assertOk();
    $this->post(route('workspace.store', 'items'), [
        'name' => 'SLD Basic', 'record_date' => '2026-12-07', 'status' => 'draft',
        'created_by' => 999, 'total_paise' => 999999, 'module' => 'users',
    ])->assertSessionHasNoErrors()->assertRedirect(route('workspace.index', 'items'));
    $record = BusinessRecord::query()->sole();
    $this->assertDatabaseHas('business_records', ['id' => $record->id, 'module' => 'items', 'created_by' => $user->id, 'total_paise' => 0]);
    $this->get(route('workspace.show', ['items', $record->id]))->assertForbidden();
    $this->assertDatabaseHas('activities', ['actor_id' => $user->id, 'action' => 'Created', 'subject_id' => $record->id]);
});

test('private records stay invisible across users including direct urls', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view', 'edit', 'delete']]]);
    $owner = User::factory()->for($role)->create();
    $other = User::factory()->for($role)->create();
    $record = BusinessRecord::factory()->create(['name' => 'PRIVATE DEVICE', 'created_by' => $owner->id, 'updated_by' => $owner->id]);

    $this->actingAs($other)->get(route('workspace.index', 'items'))->assertOk()->assertDontSee('PRIVATE DEVICE');
    $this->get(route('workspace.show', ['items', $record->id]))->assertNotFound();
    $this->get(route('workspace.edit', ['items', $record->id]))->assertNotFound();
    $this->delete(route('workspace.destroy', ['items', $record->id]))->assertNotFound();
    $this->assertDatabaseHas('business_records', ['id' => $record->id, 'deleted_at' => null]);
});

test('group members can edit and delete shared data and the actor is recorded', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view', 'edit', 'delete']]]);
    $owner = User::factory()->for($role)->create();
    $member = User::factory()->for($role)->create();
    $group = UserGroup::factory()->create();
    $group->members()->attach([$owner->id, $member->id]);
    $record = BusinessRecord::factory()->for($group, 'group')->create(['created_by' => $owner->id, 'updated_by' => $owner->id]);

    $this->actingAs($member)->put(route('workspace.update', ['items', $record->id]), [
        'name' => 'Edited by member', 'record_date' => '2026-12-07', 'status' => 'draft', 'user_group_id' => $group->id,
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('business_records', ['id' => $record->id, 'name' => 'Edited by member', 'created_by' => $owner->id, 'updated_by' => $member->id]);
    $this->assertDatabaseHas('activities', ['actor_id' => $member->id, 'action' => 'Updated', 'subject_id' => $record->id]);

    $this->delete(route('workspace.destroy', ['items', $record->id]))->assertRedirect();
    $this->assertSoftDeleted($record);
    expect(Activity::query()->where('action', 'Deleted')->sole()->before['name'])->toBe('Edited by member');
});

test('group visibility never bypasses action permissions', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view']]]);
    $user = User::factory()->for($role)->create();
    $group = UserGroup::factory()->create();
    $group->members()->attach($user);
    $record = BusinessRecord::factory()->for($group, 'group')->create();

    $this->actingAs($user)->get(route('workspace.show', ['items', $record->id]))->assertOk();
    $this->delete(route('workspace.destroy', ['items', $record->id]))->assertForbidden();
});

test('removing a group member revokes access to other members records', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['view']]]);
    $user = User::factory()->for($role)->create();
    $group = UserGroup::factory()->create();
    $group->members()->attach($user);
    $record = BusinessRecord::factory()->for($group, 'group')->create();

    $group->members()->detach($user);
    $this->actingAs($user)->get(route('workspace.show', ['items', $record->id]))->assertNotFound();
});

test('administrators see records from every owner', function (string $key) {
    $role = Role::query()->where('system_key', $key)->sole();
    $admin = User::factory()->for($role)->create();
    $record = BusinessRecord::factory()->create(['name' => 'Cross owner device']);

    $this->actingAs($admin)->get(route('workspace.index', 'items'))->assertOk()->assertSee('Cross owner device');
    $this->get(route('workspace.show', ['items', $record->id]))->assertOk();
})->with(['admin', 'super-admin']);

test('non super admin roles cannot administer access even with forged grants', function (string $key) {
    $role = Role::query()->where('system_key', $key)->sole();
    $role->update(['permissions' => ['roles' => ['view', 'create'], 'groups' => ['view', 'create']]]);
    $user = User::factory()->for($role)->create();

    $this->actingAs($user)->get(route('access.index', 'roles'))->assertForbidden();
    $this->post(route('access.store', 'groups'), ['name' => 'Forged group'])->assertForbidden();
    $this->assertDatabaseMissing('user_groups', ['name' => 'Forged group']);
})->with(['admin', 'company', 'cnf', 'distributor', 'dealer']);

test('super admin can create a group with members and a membership audit snapshot', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $member = User::factory()->create();

    $this->actingAs($admin)->post(route('access.store', 'groups'), ['name' => 'North network', 'members' => [$member->id]])->assertSessionHasNoErrors();
    $group = UserGroup::query()->sole();
    $this->assertDatabaseHas('user_group_members', ['user_id' => $member->id, 'user_group_id' => $group->id]);
    expect(Activity::query()->sole()->after['members'])->toBe([$member->id]);
});

test('super admin can set role permissions and user overrides without logging secrets', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $role = Role::query()->where('system_key', 'dealer')->sole();

    $this->actingAs($admin)->put(route('access.update', ['permissions', $role->id]), ['name' => $role->name, 'permissions' => ['items' => ['view', 'create']]])->assertSessionHasNoErrors();
    $this->post(route('access.store', 'users'), [
        'name' => 'Dealer One', 'email' => 'dealer@example.com', 'password' => 'SecretPassword123',
        'role_id' => $role->id, 'override_modules' => ['items'], 'permissions' => ['items' => ['view']],
    ])->assertSessionHasNoErrors();
    $user = User::query()->where('email', 'dealer@example.com')->sole();
    expect($user->hasModulePermission('items', 'create'))->toBeFalse();
    expect(Activity::query()->where('subject_type', User::class)->sole()->after)->not->toHaveKey('password');
});

test('users cannot share a record with a group they do not belong to', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['create']]]);
    $user = User::factory()->for($role)->create();
    $group = UserGroup::factory()->create();

    $this->actingAs($user)->post(route('workspace.store', 'items'), ['name' => 'Invalid share', 'record_date' => '2026-12-07', 'status' => 'draft', 'user_group_id' => $group->id])->assertForbidden();
    $this->assertDatabaseCount('business_records', 0);
    $this->assertDatabaseCount('activities', 0);
});

test('posted purchases and sales update stock and preserve precise totals', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $item = BusinessRecord::factory()->create(['created_by' => $admin->id, 'updated_by' => $admin->id]);
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $admin->id, 'updated_by' => $admin->id]);
    $input = ['name' => 'Purchase 10 devices', 'record_date' => '2026-12-07', 'status' => 'posted', 'item_id' => $item->id, 'party_id' => $party->id, 'quantity' => 10, 'rate' => '100.10', 'tax' => '18'];

    $this->actingAs($admin)->post(route('workspace.store', 'purchase'), $input)->assertSessionHasNoErrors();
    $this->assertDatabaseHas('business_records', ['module' => 'purchase', 'quantity' => 10, 'rate_paise' => 10010, 'total_paise' => 118118]);
    $this->post(route('workspace.store', 'sales-invoice'), array_replace($input, ['name' => 'Sale 3 devices', 'quantity' => 3]))->assertSessionHasNoErrors();
    $this->get(route('workspace.index', 'current-stocks'))->assertOk()->assertSee('7 units');
    $this->assertDatabaseCount('activities', 2);
});

test('stock cannot become negative on sale edit or purchase deletion', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $item = BusinessRecord::factory()->create(['created_by' => $admin->id, 'updated_by' => $admin->id]);
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $admin->id, 'updated_by' => $admin->id]);
    $purchase = BusinessRecord::factory()->posted()->create(['module' => 'purchase', 'item_id' => $item->id, 'party_id' => $party->id, 'quantity' => 2, 'created_by' => $admin->id, 'updated_by' => $admin->id]);
    $sale = BusinessRecord::factory()->posted()->create(['module' => 'sales-invoice', 'item_id' => $item->id, 'party_id' => $party->id, 'quantity' => 1, 'created_by' => $admin->id, 'updated_by' => $admin->id]);
    $input = ['name' => 'Too many', 'record_date' => '2026-12-07', 'status' => 'posted', 'item_id' => $item->id, 'party_id' => $party->id, 'quantity' => 3, 'rate' => 100];

    $this->actingAs($admin)->post(route('workspace.store', 'sales-invoice'), $input)->assertSessionHasErrors(['quantity' => 'Insufficient stock. This change would make the item stock negative.']);
    $this->put(route('workspace.update', ['sales-invoice', $sale->id]), $input)->assertSessionHasErrors('quantity');
    $this->delete(route('workspace.destroy', ['purchase', $purchase->id]))->assertSessionHasErrors('quantity');
    $this->assertDatabaseCount('business_records', 4);
    $this->assertDatabaseHas('business_records', ['id' => $sale->id, 'quantity' => 1]);
    $this->assertDatabaseHas('business_records', ['id' => $purchase->id, 'deleted_at' => null]);
    $this->assertDatabaseCount('activities', 0);
});

test('draft entries do not add inventory and invalid inputs do not save', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $item = BusinessRecord::factory()->create(['created_by' => $admin->id, 'updated_by' => $admin->id]);
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $admin->id, 'updated_by' => $admin->id]);
    $input = ['name' => 'Draft purchase', 'record_date' => '2026-12-07', 'status' => 'draft', 'item_id' => $item->id, 'party_id' => $party->id, 'quantity' => 5, 'rate' => 100];

    $this->actingAs($admin)->post(route('workspace.store', 'purchase'), $input)->assertSessionHasNoErrors();
    $this->get(route('workspace.index', 'current-stocks'))->assertOk()->assertSee('No stock movements yet');
    $this->post(route('workspace.store', 'purchase'), array_replace($input, ['quantity' => -1, 'rate' => -4]))->assertSessionHasErrors(['quantity', 'rate']);
    $this->assertDatabaseCount('business_records', 3);
});

test('report filters apply to scoped data and exclude drafts', function () {
    $role = Role::factory()->create(['permissions' => ['sale-report' => ['view']]]);
    $user = User::factory()->for($role)->create();
    BusinessRecord::factory()->posted()->create(['module' => 'sales-invoice', 'name' => 'OWN POSTED', 'created_by' => $user->id, 'updated_by' => $user->id]);
    BusinessRecord::factory()->create(['module' => 'sales-invoice', 'name' => 'OWN DRAFT', 'created_by' => $user->id, 'updated_by' => $user->id]);
    BusinessRecord::factory()->posted()->create(['module' => 'sales-invoice', 'name' => 'OTHER PRIVATE']);

    $this->actingAs($user)->get(route('workspace.index', 'sale-report'))->assertOk()->assertSee('OWN POSTED')->assertDontSee('OWN DRAFT')->assertDontSee('OTHER PRIVATE');
    $this->get(route('workspace.index', ['module' => 'sale-report', 'from' => '2026-12-08']))->assertOk()->assertDontSee('OWN POSTED');
});

test('user content is escaped and unknown modules are rejected', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    BusinessRecord::factory()->create(['name' => '<script>alert(1)</script>']);

    $this->actingAs($admin)->get(route('workspace.index', 'items'))->assertOk()->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    $this->get(route('workspace.index', 'nonexistent'))->assertNotFound();
    $this->post(route('workspace.store', 'sale-report'), [])->assertNotFound();
});

test('super admin can render every menu and supported create form', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();

    $this->actingAs($admin);
    foreach (ModuleCatalog::all() as $module => $label) {
        $this->get(route(ModuleCatalog::isAccess($module) ? 'access.index' : 'workspace.index', $module))->assertOk();
        if (! ModuleCatalog::isReport($module) && ! in_array($module, ['activity', 'permissions'], true)) {
            $this->get(route(ModuleCatalog::isAccess($module) ? 'access.create' : 'workspace.create', $module))->assertOk();
        }
    }
});

test('teams pages and team prefixed dashboard have been removed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/settings/teams')->assertNotFound();
    $this->get('/old-team/dashboard')->assertNotFound();
});

test('group members cannot change the sharing of another creators record', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['edit']]]);
    $member = User::factory()->for($role)->create();
    $group = UserGroup::factory()->create();
    $group->members()->attach($member);
    $record = BusinessRecord::factory()->for($group, 'group')->create();

    $this->actingAs($member)->put(route('workspace.update', ['items', $record->id]), [
        'name' => 'Stolen item', 'record_date' => '2026-12-07', 'status' => 'draft', 'user_group_id' => null,
    ])->assertForbidden();
    $this->assertDatabaseHas('business_records', ['id' => $record->id, 'user_group_id' => $group->id, 'name' => $record->name]);
    $this->assertDatabaseCount('activities', 0);
});

test('private transactions cannot consume inventory belonging to a shared group', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $group = UserGroup::factory()->create();
    $item = BusinessRecord::factory()->for($group, 'group')->create();
    $party = BusinessRecord::factory()->for($group, 'group')->create(['module' => 'parties']);

    $this->actingAs($admin)->post(route('workspace.store', 'sales-invoice'), [
        'name' => 'Private sale', 'record_date' => '2026-12-07', 'status' => 'posted',
        'item_id' => $item->id, 'party_id' => $party->id, 'quantity' => 1,
    ])->assertSessionHasErrors('party_id');
    $this->assertDatabaseCount('business_records', 2);
    $this->assertDatabaseCount('activities', 0);
});

test('sharing of a referenced master record cannot be changed', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $group = UserGroup::factory()->create();
    $item = BusinessRecord::factory()->create(['created_by' => $admin->id, 'updated_by' => $admin->id]);
    BusinessRecord::factory()->posted()->create(['module' => 'purchase', 'item_id' => $item->id, 'created_by' => $admin->id, 'updated_by' => $admin->id]);

    $this->actingAs($admin)->put(route('workspace.update', ['items', $item->id]), [
        'name' => $item->name, 'record_date' => '2026-12-07', 'status' => 'draft', 'user_group_id' => $group->id,
    ])->assertSessionHasErrors('user_group_id');
    $this->assertDatabaseHas('business_records', ['id' => $item->id, 'user_group_id' => null]);
});

test('deleting a referenced master record preserves transaction history', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $item = BusinessRecord::factory()->create();
    BusinessRecord::factory()->posted()->create(['module' => 'purchase', 'item_id' => $item->id]);

    $this->actingAs($admin)->delete(route('workspace.destroy', ['items', $item->id]))->assertSessionHasErrors('record');
    $this->assertDatabaseHas('business_records', ['id' => $item->id, 'deleted_at' => null]);
});

test('account deletion preserves the last super admin and business ownership', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();

    $this->actingAs($admin);
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasErrors('password');
    $this->assertAuthenticatedAs($admin);
    $this->assertModelExists($admin);

    $owner = User::factory()->create();
    BusinessRecord::factory()->create(['created_by' => $owner->id, 'updated_by' => $owner->id]);
    $this->actingAs($owner);
    Livewire::test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasErrors('password');
    $this->assertAuthenticatedAs($owner);
    $this->assertModelExists($owner);
});

test('edit only and delete only users can select accessible records without gaining view permission', function (string $action) {
    $role = Role::factory()->create(['permissions' => ['items' => [$action]]]);
    $user = User::factory()->for($role)->create();
    $record = BusinessRecord::factory()->create(['created_by' => $user->id, 'updated_by' => $user->id]);

    $this->actingAs($user)->get(route('workspace.index', 'items'))->assertOk()->assertSee($record->name)->assertDontSee('Gross entry total')->assertDontSee('AMOUNT');
    $this->get(route('workspace.show', ['items', $record->id]))->assertForbidden();
})->with(['edit', 'delete']);

test('audit history retains the actor name after an eligible account is deleted', function () {
    $actor = User::factory()->create(['name' => 'Original Actor']);
    $group = UserGroup::factory()->create();
    Activity::record($actor, 'Updated', $group, ['name' => 'Before'], ['name' => 'After']);

    $actor->delete();

    $this->assertDatabaseHas('activities', ['actor_id' => null, 'actor_name' => 'Original Actor', 'action' => 'Updated']);
});
