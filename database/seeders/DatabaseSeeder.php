<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Default login accounts cannot be seeded in production.');
        }
        DB::transaction(function (): void {
            $this->call([RoleSeeder::class, PermissionSeeder::class, UserSeeder::class]);
        });
        $this->command?->info('SLD access setup ready: roles, permissions and six login accounts. No business data seeded.');
        $this->command?->info('Logins: superadmin@gmail.com, admin@gmail.com, company@gmail.com, cnf@gmail.com, distributor@gmail.com, dealer@gmail.com');
        $this->command?->info('Initial password for new accounts: '.UserSeeder::PASSWORD);
    }
}
