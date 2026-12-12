<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

test('every seeded account can log in and start with an empty workspace', function (string $email) {
    $this->seed(DatabaseSeeder::class);

    $this->post(route('login.store'), ['email' => $email, 'password' => 'password'])->assertSessionHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs(User::query()->where('email', $email)->sole());
    $this->get(route('dashboard'))->assertOk()->assertSee('Business overview');
    $this->get(route('inventory.current'))->assertOk()->assertViewHas('quantity', 0);
    $this->get(route('workspace.index', 'items'))->assertOk();
})->with(['superadmin@gmail.com', 'admin@gmail.com', 'company@gmail.com', 'cnf@gmail.com', 'distributor@gmail.com', 'dealer@gmail.com']);

test('repeating access seeding preserves changed passwords user names role grants and permission bundles', function () {
    $this->seed(DatabaseSeeder::class);
    $admin = User::query()->where('email', 'superadmin@gmail.com')->sole();
    $admin->forceFill(['name' => 'Updated administrator', 'password' => 'ChangedPassword123'])->save();
    $role = Role::query()->where('system_key', 'dealer')->sole();
    $role->permissionSets()->detach();
    $role->update(['permissions' => ['current-stocks' => ['view']]]);
    $permission = Permission::query()->where('name', 'Inventory viewer')->sole();
    $permission->update(['permissions' => ['items' => ['view', 'edit']]]);

    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('users', 6);
    $this->assertDatabaseCount('roles', 6);
    $this->assertDatabaseCount('permissions', 4);
    $this->assertDatabaseCount('user_groups', 0);
    expect(Hash::check('ChangedPassword123', $admin->fresh()->password))->toBeTrue();
    expect($admin->fresh()->name)->toBe('Updated administrator');
    expect($role->fresh()->permissions)->toBe(['current-stocks' => ['view']]);
    expect($role->permissionSets()->count())->toBe(0);
    expect($permission->fresh()->permissions)->toBe(['items' => ['view', 'edit']]);
});
