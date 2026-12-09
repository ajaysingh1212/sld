<?php

namespace Database\Seeders;

use App\Models\Activity;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use RuntimeException;

class UserSeeder extends SldSeeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Sample login accounts cannot be seeded in production.');
        }
        foreach (['super-admin' => 'SLD Super Admin', 'admin' => 'SLD Admin', 'company' => 'SLD Bihar Company', 'cnf' => 'Magadh CNF', 'distributor' => 'Patna Distributor', 'dealer' => 'Patna Auto Dealer'] as $key => $name) {
            $role = Role::query()->where('system_key', $key)->sole();
            $user = User::query()->firstOrNew(['email' => $key.'@sld.test']);
            if (! $user->exists) {
                $user->forceFill([
                    'name' => $name, 'password' => self::PASSWORD, 'email_verified_at' => now(), 'role_id' => $role->id,
                    'company_profile' => ['name' => $name, 'address' => 'Exhibition Road, Patna, Bihar 800001', 'phone' => '9000000001', 'email' => $key.'@sld.test', 'gst' => '10ABCDE1234F1Z5', 'pan' => 'ABCDE1234F', 'theme' => '#7955df', 'bank' => 'State Bank of India, Patna', 'terms' => 'Devices supplied against the serial numbers listed. Payment due as agreed.'],
                ])->save();
                Activity::record($user, 'Seeded user', $user, null, $user->toArray());
            }
            if (! $role->isProtected() && $user->wasRecentlyCreated) {
                $role->permissionSets()->syncWithoutDetaching(Permission::query()->pluck('id')->all());
            }
        }
    }
}
