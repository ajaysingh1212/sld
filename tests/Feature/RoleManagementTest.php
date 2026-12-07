<?php

use App\Models\Activity;
use App\Models\Role;
use App\Models\User;

test('role editor offers project menu column and module bulk permission controls', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();

    $this->actingAs($admin)->get(route('access.create', 'roles'))->assertOk()
        ->assertSee('Select all project permissions')
        ->assertSee('Select all Sales permissions')
        ->assertSee('Select all view permissions')
        ->assertSee('All Items permissions')
        ->assertSee('A role that fits the responsibility.');
});

test('a super admin can create a role with multiple menus and all their allowed actions', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();

    $this->actingAs($admin)->post(route('access.store', 'roles'), [
        'name' => 'Regional operations',
        'permissions' => [
            'items' => ['view', 'create', 'edit', 'delete'],
            'parties' => ['view', 'create', 'edit', 'delete'],
            'current-stocks' => ['view'],
        ],
    ])->assertSessionHasNoErrors()->assertRedirect(route('access.index', 'roles'));

    $role = Role::query()->where('name', 'Regional operations')->sole();
    expect($role->permissions['items'])->toBe(['view', 'create', 'edit', 'delete']);
    expect($role->permissions['parties'])->toBe(['view', 'create', 'edit', 'delete']);
    expect($role->permissions['current-stocks'])->toBe(['view']);
    $this->assertDatabaseHas('activities', ['actor_id' => $admin->id, 'subject_id' => $role->id, 'action' => 'Created']);
});

test('clearing every permission saves an empty role instead of restoring old grants', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $role = Role::factory()->create(['permissions' => ['items' => ['view', 'create']]]);

    $this->actingAs($admin)->put(route('access.update', ['roles', $role->id]), ['name' => $role->name])->assertSessionHasNoErrors();

    expect($role->fresh()->permissions)->toBe([]);
    expect(Activity::query()->sole()->before['permissions']['items'])->toBe(['view', 'create']);
    expect(Activity::query()->sole()->after['permissions'])->toBe([]);
});

test('unused roles can be deleted with audit history including ordinary system roles', function (string $kind) {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $role = $kind === 'custom' ? Role::factory()->create() : Role::query()->where('system_key', 'company')->sole();

    $this->actingAs($admin)->delete(route('access.destroy', ['roles', $role->id]))->assertSessionHasNoErrors()->assertRedirect();

    $this->assertModelMissing($role);
    $this->assertDatabaseHas('activities', ['actor_id' => $admin->id, 'action' => 'Deleted', 'subject_id' => $role->id]);
})->with(['custom', 'system']);

test('administrator roles cannot be deleted', function (string $key) {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $role = Role::query()->where('system_key', $key)->sole();

    $this->actingAs($admin)->delete(route('access.destroy', ['roles', $role->id]))->assertSessionHasErrors('record');

    $this->assertModelExists($role);
    $this->assertDatabaseCount('activities', 0);
})->with(['admin', 'super-admin']);

test('assigned roles cannot be deleted until users are reassigned', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $role = Role::factory()->create();
    $member = User::factory()->for($role)->create();

    $this->actingAs($admin)->delete(route('access.destroy', ['roles', $role->id]))->assertSessionHasErrors('record');

    $this->assertModelExists($role);
    expect($member->fresh()->role_id)->toBe($role->id);
    $this->get(route('access.index', 'roles'))->assertOk()->assertSee('Reassign 1 users before deleting this role');
});

test('role list and detail provide named icon actions and escaped content', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $role = Role::factory()->create(['name' => 'Warehouse manager', 'permissions' => ['items' => ['view']]]);
    $dangerous = Role::factory()->create(['name' => '<script>bad()</script>']);

    $this->actingAs($admin)->get(route('access.index', ['module' => 'roles', 'search' => 'Warehouse']))->assertOk()
        ->assertSee('aria-label="View Warehouse manager"', false)
        ->assertSee('aria-label="Edit Warehouse manager"', false)
        ->assertSee('aria-label="Delete Warehouse manager"', false);
    $this->get(route('access.show', ['roles', $role->id]))->assertOk()->assertSee('Warehouse manager')->assertSee('Role permissions');
    $this->get(route('access.show', ['roles', $dangerous->id]))->assertOk()->assertSee('&lt;script&gt;bad()&lt;/script&gt;', false)->assertDontSee('<script>bad()</script>', false);
});

test('ordinary roles cannot access role detail or delete endpoints', function () {
    $role = Role::factory()->create();
    $user = User::factory()->for($role)->create();

    $this->actingAs($user)->get(route('access.show', ['roles', $role->id]))->assertForbidden();
    $this->delete(route('access.destroy', ['roles', $role->id]))->assertForbidden();
    $this->assertModelExists($role);
});
