<?php

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\StockUnit;
use App\Models\User;
use App\Models\UserGroup;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Hash;

test('fresh seeder creates every role and an accessible populated workspace', function () {
    $this->freezeTime();
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('roles', 6);
    $this->assertDatabaseCount('users', 6);
    $this->assertDatabaseCount('user_group_members', 6);
    $admin = User::query()->where('email', 'super-admin@sld.test')->sole();
    expect($admin->isSuperAdmin())->toBeTrue();
    expect(Hash::check('Sld@Demo123!', $admin->password))->toBeTrue();
    $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('Business overview');
    $this->get(route('inventory.current'))->assertOk()->assertViewHas('quantity', 30);
    $dealer = User::query()->where('email', 'dealer@sld.test')->sole();
    $this->actingAs($dealer)->get(route('inventory.current'))->assertOk()->assertViewHas('quantity', 3);
    $this->get(route('workspace.index', 'items'))->assertOk()->assertSee('SLD Fuel Controller');
    $company = User::query()->where('email', 'company@sld.test')->sole();
    $this->actingAs($company)->get(route('inventory.current'))->assertOk()->assertViewHas('quantity', 18);
    expect(Activity::query()->count())->toBeGreaterThan(50);
});

test('fresh seeder is repeatable and preserves passwords and edits', function () {
    $this->seed(DatabaseSeeder::class);
    $counts = [User::query()->count(), BusinessRecord::query()->count(), Activity::query()->count(), Invoice::query()->count(), StockUnit::query()->count()];
    $admin = User::query()->where('email', 'super-admin@sld.test')->sole();
    $admin->forceFill(['password' => 'ChangedDemoPassword123'])->save();
    $item = BusinessRecord::query()->where('reference', 'SLD-FUEL-001')->sole();
    $item->update(['name' => 'Edited device']);

    $this->seed(DatabaseSeeder::class);

    expect([User::query()->count(), BusinessRecord::query()->count(), Activity::query()->count(), Invoice::query()->count(), StockUnit::query()->count()])->toBe($counts);
    expect(Hash::check('ChangedDemoPassword123', $admin->fresh()->password))->toBeTrue();
    expect($item->fresh()->name)->toBe('Edited device');
    expect(UserGroup::query()->count())->toBe(1);
    expect(Role::query()->count())->toBe(6);
});
