<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use App\ModuleCatalog;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [];
        foreach (array_keys(ModuleCatalog::all()) as $module) {
            $actions = ModuleCatalog::assignableActions($module);
            if ($actions !== []) {
                $permissions[$module] = $actions;
            }
        }
        foreach (['super-admin' => 'Super Admin', 'admin' => 'Admin', 'company' => 'Company', 'cnf' => 'CNF', 'distributor' => 'Distributor', 'dealer' => 'Dealer'] as $key => $name) {
            $role = Role::query()->firstOrCreate(['system_key' => $key], ['name' => $name, 'permissions' => []]);
            if (! $role->isProtected() && $role->permissions === [] && ! User::query()->where('role_id', $role->id)->exists()) {
                $role->update(['permissions' => $permissions]);
            }
        }
    }
}
