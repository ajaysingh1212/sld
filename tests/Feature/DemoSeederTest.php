<?php

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Role;
use App\Models\User;
use App\Models\UserGroup;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Hash;

test('demo seeder creates every role and an accessible populated workspace', function () {
    $this->freezeTime();
    $this->seed(DemoSeeder::class);

    $this->assertDatabaseCount('roles', 6);
    $this->assertDatabaseCount('users', 6);
    $this->assertDatabaseCount('user_group_members', 6);
    $admin = User::query()->where('email', 'super-admin@sld.test')->sole();
    expect($admin->isSuperAdmin())->toBeTrue();
    expect(Hash::check('Sld@Demo123!', $admin->password))->toBeTrue();
    $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee('Business overview');
    $this->get(route('workspace.index', 'current-stocks'))->assertOk()->assertSee('105 units');
    $dealer = User::query()->where('email', 'dealer@sld.test')->sole();
    $this->actingAs($dealer)->get(route('workspace.index', 'items'))->assertOk()->assertSee('Dealer private device');
    $company = User::query()->where('email', 'company@sld.test')->sole();
    $this->actingAs($company)->get(route('workspace.index', 'items'))->assertOk()->assertDontSee('Dealer private device')->assertSee('SLD Pro');
    expect(Activity::query()->count())->toBeGreaterThan(50);
});

test('demo seeder is repeatable and preserves passwords and edits', function () {
    $this->seed(DemoSeeder::class);
    $counts = [User::query()->count(), BusinessRecord::query()->count(), Activity::query()->count()];
    $admin = User::query()->where('email', 'super-admin@sld.test')->sole();
    $admin->forceFill(['password' => 'ChangedDemoPassword123'])->save();
    $item = BusinessRecord::query()->where('reference', 'DEMO-SKU-01')->sole();
    $item->update(['name' => 'Edited device']);

    $this->seed(DemoSeeder::class);

    expect([User::query()->count(), BusinessRecord::query()->count(), Activity::query()->count()])->toBe($counts);
    expect(Hash::check('ChangedDemoPassword123', $admin->fresh()->password))->toBeTrue();
    expect($item->fresh()->name)->toBe('Edited device');
    expect(UserGroup::query()->count())->toBe(1);
    expect(Role::query()->count())->toBe(6);
});
