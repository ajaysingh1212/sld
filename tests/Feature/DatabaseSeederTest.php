<?php

use App\Models\BusinessRecord;
use App\Models\Permission;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

test('fresh seeding creates only access configuration and users with all business tables empty', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('roles', 6);
    $this->assertDatabaseCount('permissions', 4);
    $this->assertDatabaseCount('users', 6);
    $this->assertDatabaseCount('permission_role', 16);
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        if (! in_array($table, ['migrations', 'roles', 'permissions', 'users', 'permission_role'], true)) {
            $this->assertDatabaseCount($table, 0);
        }
    }
});

test('seeded role logins have the requested email verified identity and hashed password', function (string $key, string $email) {
    $this->seed(DatabaseSeeder::class);
    $user = User::query()->where('email', $email)->sole();

    expect($user->role->system_key)->toBe($key);
    expect($user->email_verified_at)->not->toBeNull();
    expect($user->password)->not->toBe('password');
    expect(Hash::check('password', $user->password))->toBeTrue();
    expect($user->company_profile)->toBeNull();
})->with([
    ['super-admin', 'superadmin@gmail.com'], ['admin', 'admin@gmail.com'], ['company', 'company@gmail.com'],
    ['cnf', 'cnf@gmail.com'], ['distributor', 'distributor@gmail.com'], ['dealer', 'dealer@gmail.com'],
]);

test('permission seeding includes activation and replacement access without operational records', function () {
    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseHas('permissions', ['name' => 'Sales operations']);
    $this->assertDatabaseHas('permissions', ['name' => 'Inventory viewer']);
    expect(Permission::query()->where('name', 'Activation requests and reports')->sole()->permissions)->toBe(['activation' => ['view', 'create'], 'activation-report' => ['view']]);
    expect(Permission::query()->where('name', 'Replacements and replacement inventory')->sole()->permissions)->toBe(['replacement' => ['view', 'create'], 'replacement-items' => ['view']]);
    $this->assertDatabaseCount('activations', 0);
    $this->assertDatabaseCount('replacements', 0);
});

test('seeded admins retain administration and channel roles retain permitted business access', function () {
    $this->seed(DatabaseSeeder::class);

    foreach (User::query()->with('role')->get() as $user) {
        expect($user->hasModulePermission('sales-invoice', 'create'))->toBeTrue();
        expect($user->hasModulePermission('estimate-quotation', 'edit'))->toBeTrue();
        expect($user->hasModulePermission('current-stocks', 'view'))->toBeTrue();
        expect($user->hasModulePermission('special-stocks-out', 'create'))->toBeTrue();
        expect($user->hasModulePermission('users', 'create'))->toBe($user->isAdministrator());
        expect($user->hasModulePermission('roles', 'delete'))->toBe($user->isAdministrator());
    }
});

test('repeating access setup preserves existing business entries rather than generating sample data', function () {
    $this->seed(DatabaseSeeder::class);
    $owner = User::query()->where('email', 'company@gmail.com')->sole();
    $item = BusinessRecord::factory()->create(['module' => 'items', 'name' => 'Real catalog item', 'created_by' => $owner->id, 'updated_by' => $owner->id]);

    $this->seed(DatabaseSeeder::class);

    $this->assertDatabaseCount('business_records', 1);
    $this->assertDatabaseCount('items', 1);
    $this->assertDatabaseCount('stock_units', 0);
    $this->assertDatabaseCount('invoices', 0);
    expect($item->fresh()->name)->toBe('Real catalog item');
});

test('default login seeders refuse production before creating accounts or permissions', function (string $seeder) {
    app()->detectEnvironment(fn (): string => 'production');
    try {
        expect(fn () => app($seeder)->run())->toThrow(RuntimeException::class, 'Default login accounts cannot be seeded in production.');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('permissions', 0);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
})->with([DatabaseSeeder::class, UserSeeder::class]);
