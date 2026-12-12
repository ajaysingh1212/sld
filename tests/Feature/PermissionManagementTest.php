<?php

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGroup;
use App\ModuleCatalog;
use Database\Seeders\PermissionSeeder;

test('administrators have every project permission despite empty grants and explicit overrides', function (string $key) {
    $role = Role::query()->where('system_key', $key)->sole();
    $user = User::factory()->for($role)->create(['permission_overrides' => ['items' => [], 'roles' => [], 'permissions' => []]]);

    foreach (array_keys(ModuleCatalog::all()) as $module) {
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            expect($user->hasModulePermission($module, $action))->toBeTrue();
        }
    }
    expect($user->hasModulePermission('unknown-module', 'delete'))->toBeFalse();
    expect($user->hasModulePermission('items', 'unknown-action'))->toBeFalse();
})->with(['admin', 'super-admin']);

test('both administrators can create update assign and delete permission sets with audit history', function (string $key) {
    $admin = User::factory()->for(Role::query()->where('system_key', $key)->sole())->create();
    $role = Role::factory()->create();

    $this->actingAs($admin)->post(route('access.store', 'permissions'), [
        'name' => 'Sales access', 'description' => 'Channel sales permissions',
        'permissions' => ['sales-invoice' => ['view', 'create', 'edit', 'delete'], 'items' => ['view']],
        'role_ids' => [$role->id],
    ])->assertSessionHasNoErrors()->assertRedirect(route('access.index', 'permissions'));

    $permission = Permission::query()->sole();
    $this->assertDatabaseHas('permission_role', ['permission_id' => $permission->id, 'role_id' => $role->id]);
    expect($permission->permissions['sales-invoice'])->toBe(['view', 'create', 'edit', 'delete']);
    $this->assertDatabaseHas('activities', ['actor_id' => $admin->id, 'action' => 'Created', 'subject_type' => Permission::class, 'subject_id' => $permission->id]);

    $this->put(route('access.update', ['permissions', $permission->id]), [
        'name' => 'Sales view access', 'description' => 'Read only',
        'permissions' => ['sales-invoice' => ['view']], 'role_ids' => [$role->id],
    ])->assertSessionHasNoErrors();
    expect($permission->fresh()->permissions)->toBe(['sales-invoice' => ['view']]);
    expect(Activity::query()->where('action', 'Updated')->sole()->before['permissions']['sales-invoice'])->toBe(['view', 'create', 'edit', 'delete']);
    expect(Activity::query()->where('action', 'Updated')->sole()->after['role_ids'])->toBe([$role->id]);

    $this->delete(route('access.destroy', ['permissions', $permission->id]))->assertSessionHasNoErrors()->assertRedirect();
    $this->assertModelMissing($permission);
    $this->assertDatabaseMissing('permission_role', ['permission_id' => $permission->id]);
    expect(Activity::query()->where('action', 'Deleted')->sole()->before['role_ids'])->toBe([$role->id]);
})->with(['admin', 'super-admin']);

test('permission listing contains actual permission sets with create view edit delete icons', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $permission = Permission::factory()->create(['name' => 'Warehouse access']);
    $role = Role::factory()->create(['name' => 'Unrelated role']);
    $permission->roles()->attach($role);

    $this->actingAs($admin)->get(route('access.index', 'permissions'))->assertOk()
        ->assertViewHas('entries', fn ($entries): bool => $entries->total() === 1 && $entries->first() instanceof Permission)
        ->assertSee('aria-label="Create permissions"', false)
        ->assertSee('aria-label="View Warehouse access"', false)
        ->assertSee('aria-label="Edit Warehouse access"', false)
        ->assertSee('aria-label="Delete Warehouse access"', false);
    $this->get(route('access.create', 'permissions'))->assertOk()->assertSee('Permission name')->assertSee('Assign to roles');
    $this->get(route('access.edit', ['permissions', $permission->id]))->assertOk()->assertSee('Warehouse access');
    $this->get(route('access.show', ['permissions', $permission->id]))->assertOk()->assertSee('Permission set grants')->assertSee('Unrelated role');
});

test('permission edits and deletion grant and revoke actual user access on subsequent requests', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $role = Role::factory()->create();
    $user = User::factory()->for($role)->create();
    $record = BusinessRecord::factory()->create(['created_by' => $user->id, 'updated_by' => $user->id]);
    $permission = Permission::factory()->create(['permissions' => ['items' => ['view', 'edit']]]);
    $permission->roles()->attach($role);

    $this->actingAs($user->fresh())->get(route('workspace.show', ['items', $record->id]))->assertOk();
    $this->get(route('workspace.edit', ['items', $record->id]))->assertOk();

    $this->actingAs($admin)->put(route('access.update', ['permissions', $permission->id]), [
        'name' => $permission->name, 'permissions' => ['items' => ['view']], 'role_ids' => [$role->id],
    ])->assertSessionHasNoErrors();

    $this->actingAs($user->fresh())->get(route('workspace.show', ['items', $record->id]))->assertOk();
    $this->get(route('workspace.edit', ['items', $record->id]))->assertForbidden();

    $this->actingAs($admin)->delete(route('access.destroy', ['permissions', $permission->id]))->assertSessionHasNoErrors();
    $this->actingAs($user->fresh())->get(route('workspace.index', 'items'))->assertForbidden();
});

test('role grants and multiple permission sets combine while user overrides take precedence', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['create']]]);
    $first = Permission::factory()->create(['permissions' => ['items' => ['view']]]);
    $second = Permission::factory()->create(['permissions' => ['items' => ['edit']]]);
    $role->permissionSets()->attach([$first->id, $second->id]);
    $user = User::factory()->for($role)->create();

    expect($user->hasModulePermission('items', 'view'))->toBeTrue();
    expect($user->hasModulePermission('items', 'create'))->toBeTrue();
    expect($user->hasModulePermission('items', 'edit'))->toBeTrue();
    expect($user->hasModulePermission('items', 'delete'))->toBeFalse();

    $user->forceFill(['permission_overrides' => ['items' => []]])->save();
    expect($user->fresh()->canAccessModule('items'))->toBeFalse();

    $user->forceFill(['permission_overrides' => ['items' => ['view']]])->save();
    expect($user->fresh()->hasModulePermission('items', 'create'))->toBeFalse();
    expect($user->fresh()->hasModulePermission('items', 'view'))->toBeTrue();
});

test('removing a permission role assignment revokes its grants without removing direct role access', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $role = Role::factory()->create(['permissions' => ['items' => ['view']]]);
    $permission = Permission::factory()->create(['permissions' => ['items' => ['edit']]]);
    $permission->roles()->attach($role);
    $user = User::factory()->for($role)->create();

    $this->actingAs($admin)->put(route('access.update', ['permissions', $permission->id]), [
        'name' => $permission->name, 'permissions' => ['items' => ['edit']],
    ])->assertSessionHasNoErrors();

    expect($user->fresh()->hasModulePermission('items', 'view'))->toBeTrue();
    expect($user->fresh()->hasModulePermission('items', 'edit'))->toBeFalse();
    $this->assertDatabaseCount('permission_role', 0);
});

test('role editor can assign and remove reusable permission sets', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $role = Role::factory()->create();
    $permission = Permission::factory()->create(['permissions' => ['items' => ['view']]]);
    $user = User::factory()->for($role)->create();

    $this->actingAs($admin)->put(route('access.update', ['roles', $role->id]), [
        'name' => $role->name, 'permission_set_ids' => [$permission->id],
    ])->assertSessionHasNoErrors();
    expect($user->fresh()->hasModulePermission('items', 'view'))->toBeTrue();
    $this->get(route('access.show', ['roles', $role->id]))->assertOk()->assertSee($permission->name);

    $this->put(route('access.update', ['roles', $role->id]), ['name' => $role->name])->assertSessionHasNoErrors();
    expect($user->fresh()->hasModulePermission('items', 'view'))->toBeFalse();
});

test('ordinary users cannot create edit or delete permissions even with forged management grants', function (string $key) {
    $role = Role::query()->where('system_key', $key)->sole();
    $role->update(['permissions' => ['permissions' => ['view', 'create', 'edit', 'delete']]]);
    $permission = Permission::factory()->create(['permissions' => ['permissions' => ['view', 'create', 'edit', 'delete']]]);
    $permission->roles()->attach($role);
    $user = User::factory()->for($role)->create();

    $this->actingAs($user)->get(route('access.index', 'permissions'))->assertForbidden();
    $this->post(route('access.store', 'permissions'), ['name' => 'Forged'])->assertForbidden();
    $this->put(route('access.update', ['permissions', $permission->id]), ['name' => 'Forged'])->assertForbidden();
    $this->delete(route('access.destroy', ['permissions', $permission->id]))->assertForbidden();
    $this->assertDatabaseCount('permissions', 1);
    $this->assertDatabaseCount('activities', 0);
})->with(['company', 'cnf', 'distributor', 'dealer']);

test('permission validation rejects unknown menus unsupported actions and invalid role bindings', function (array $payload, string $field) {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();

    $this->actingAs($admin)->post(route('access.store', 'permissions'), ['name' => 'Invalid set'] + $payload)->assertSessionHasErrors($field);

    $this->assertDatabaseCount('permissions', 0);
    $this->assertDatabaseCount('activities', 0);
})->with([
    'unknown menu' => [['permissions' => ['unknown-menu' => ['view']]], 'permissions'],
    'unsupported action' => [['permissions' => ['items' => ['publish']]], 'permissions.items.0'],
    'report writes' => [['permissions' => ['current-stocks' => ['delete']]], 'permissions.current-stocks.0'],
    'reserved management grants' => [['permissions' => ['users' => ['create']]], 'permissions.users.0'],
    'invalid role' => [['role_ids' => [999999]], 'role_ids.0'],
]);

test('duplicate names and overlong descriptions do not update existing permissions', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    Permission::factory()->create(['name' => 'Existing']);
    $permission = Permission::factory()->create(['name' => 'Other']);

    $this->actingAs($admin)->put(route('access.update', ['permissions', $permission->id]), [
        'name' => 'Existing', 'description' => str_repeat('a', 1001),
    ])->assertSessionHasErrors(['name', 'description']);

    expect($permission->fresh()->name)->toBe('Other');
    $this->assertDatabaseCount('activities', 0);
});

test('permission sets do not reveal private records from other owners', function () {
    $role = Role::factory()->create();
    $user = User::factory()->for($role)->create();
    $permission = Permission::factory()->create(['permissions' => ['items' => ['view', 'edit', 'delete']]]);
    $permission->roles()->attach($role);
    $record = BusinessRecord::factory()->create();

    $this->actingAs($user)->get(route('workspace.show', ['items', $record->id]))->assertNotFound();
    $this->get(route('workspace.edit', ['items', $record->id]))->assertNotFound();
    $this->delete(route('workspace.destroy', ['items', $record->id]))->assertNotFound();
});

test('both administrators can create edit reshare and delete another owners records', function (string $key) {
    $admin = User::factory()->for(Role::query()->where('system_key', $key)->sole())->create();
    $record = BusinessRecord::factory()->create();
    $group = UserGroup::factory()->create();

    $this->actingAs($admin)->post(route('workspace.store', 'parties'), [
        'name' => 'Admin created party', 'record_date' => '2026-12-07', 'status' => 'draft', 'user_group_id' => $group->id,
        'type' => 'buyer', 'state' => 'Bihar', 'gst_registration' => 'unregistered', 'opening_balance_type' => 'receivable',
    ])->assertSessionHasNoErrors();
    $this->put(route('workspace.update', ['items', $record->id]), [
        'name' => 'Admin updated device', 'record_date' => '2026-12-07', 'status' => 'draft', 'user_group_id' => $group->id,
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('business_records', ['id' => $record->id, 'name' => 'Admin updated device', 'created_by' => $record->created_by, 'updated_by' => $admin->id, 'user_group_id' => $group->id]);

    $this->delete(route('workspace.destroy', ['items', $record->id]))->assertSessionHasNoErrors();
    $this->assertSoftDeleted($record);
    $this->assertDatabaseHas('activities', ['actor_id' => $admin->id, 'action' => 'Deleted', 'subject_id' => $record->id]);
})->with(['admin', 'super-admin']);

test('admin can manage users roles and groups and edit super admin profile details', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $super = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();

    $this->actingAs($admin)->post(route('access.store', 'roles'), ['name' => 'Regional dealer', 'permissions' => ['items' => ['view']]])->assertSessionHasNoErrors();
    $role = Role::query()->where('name', 'Regional dealer')->sole();
    $this->post(route('access.store', 'users'), ['name' => 'Dealer', 'email' => 'dealer-new@sld.test', 'password' => 'Password123!', 'role_id' => $role->id])->assertSessionHasNoErrors();
    $user = User::query()->where('email', 'dealer-new@sld.test')->sole();
    $this->post(route('access.store', 'groups'), ['name' => 'Admin managed group', 'members' => [$user->id]])->assertSessionHasNoErrors();
    $group = UserGroup::query()->where('name', 'Admin managed group')->sole();
    $this->put(route('access.update', ['users', $super->id]), ['name' => 'Updated super admin', 'email' => $super->email, 'role_id' => $super->role_id])->assertSessionHasNoErrors();
    expect($super->fresh()->name)->toBe('Updated super admin');

    $this->delete(route('access.destroy', ['groups', $group->id]))->assertSessionHasNoErrors();
    $this->delete(route('access.destroy', ['users', $user->id]))->assertSessionHasNoErrors();
    $this->delete(route('access.destroy', ['roles', $role->id]))->assertSessionHasNoErrors();
    $this->assertModelMissing($group);
    $this->assertModelMissing($user);
    $this->assertModelMissing($role);
});

test('last super admin remains available when administrators change user roles', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $super = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();

    $this->actingAs($admin)->put(route('access.update', ['users', $super->id]), [
        'name' => $super->name, 'email' => $super->email, 'role_id' => $admin->role_id,
    ])->assertSessionHasErrors('role_id');

    expect($super->fresh()->isSuperAdmin())->toBeTrue();
});

test('permission seeder is repeatable and preserves edited grants', function () {
    $this->seed(PermissionSeeder::class);
    $permission = Permission::query()->where('name', 'Inventory viewer')->sole();
    $permission->update(['permissions' => ['items' => ['view', 'edit']]]);

    $this->seed(PermissionSeeder::class);

    $this->assertDatabaseCount('permissions', 4);
    expect($permission->fresh()->permissions)->toBe(['items' => ['view', 'edit']]);
});

test('permission endpoints require sign in and escape user supplied names and descriptions', function () {
    $this->post(route('access.store', 'permissions'), ['name' => 'Guest permission'])->assertRedirect(route('login'));
    $this->assertDatabaseCount('permissions', 0);
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();

    $this->actingAs($admin)->post(route('access.store', 'permissions'), [
        'name' => '<script>bad()</script>', 'description' => '</textarea><script>description()</script>',
        'permissions' => ['items' => ['view']],
    ])->assertSessionHasNoErrors();
    $permission = Permission::query()->sole();

    $this->get(route('access.show', ['permissions', $permission->id]))->assertOk()
        ->assertSee('&lt;script&gt;bad()&lt;/script&gt;', false)
        ->assertDontSee('<script>bad()</script>', false)
        ->assertDontSee('<script>description()</script>', false);
    $this->get(route('access.edit', ['permissions', $permission->id]))->assertOk()
        ->assertDontSee('</textarea><script>description()</script>', false);
});

test('permission data table searches descriptions and sorts role assignment counts', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $role = Role::factory()->create();
    Permission::factory()->create(['name' => 'First', 'description' => 'Channel access']);
    $assigned = Permission::factory()->create(['name' => 'Second', 'description' => 'Channel access']);
    $assigned->roles()->attach($role);
    Permission::factory()->create(['name' => 'Excluded', 'description' => 'Different access']);

    $this->actingAs($admin)->get(route('access.index', [
        'module' => 'permissions', 'search' => 'Channel', 'sort' => 'roles_count', 'direction' => 'desc',
    ]))->assertOk()->assertViewHas('entries', fn ($entries): bool => $entries->total() === 2 && $entries->first()->name === 'Second');
});
