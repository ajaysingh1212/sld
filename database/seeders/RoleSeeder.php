<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['super-admin' => 'Super admin', 'admin' => 'Admin', 'company' => 'Company', 'cnf' => 'CNF', 'distributor' => 'Distributor', 'dealer' => 'Dealer'] as $key => $name) {
            Role::query()->firstOrCreate(['system_key' => $key], ['name' => $name, 'permissions' => []]);
        }
    }
}
