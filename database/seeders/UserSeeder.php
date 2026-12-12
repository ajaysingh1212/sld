<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Default login accounts cannot be seeded in production.');
        }
        foreach (['super-admin' => 'superadmin', 'admin' => 'admin', 'company' => 'company', 'cnf' => 'cnf', 'distributor' => 'distributor', 'dealer' => 'dealer'] as $key => $username) {
            $role = Role::query()->where('system_key', $key)->sole();
            $user = User::query()->firstOrNew(['email' => $username.'@gmail.com']);
            if (! $user->exists) {
                $user->forceFill(['name' => $role->name, 'password' => self::PASSWORD, 'email_verified_at' => now(), 'role_id' => $role->id])->save();
            }
            if (! $role->isProtected() && $user->wasRecentlyCreated) {
                $role->permissionSets()->syncWithoutDetaching(Permission::query()->pluck('id')->all());
            }
        }
    }
}
