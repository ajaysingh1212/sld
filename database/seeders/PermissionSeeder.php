<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        Permission::query()->firstOrCreate(['name' => 'Sales operations'], [
            'description' => 'Manage sales invoices and view the device catalog and stock.',
            'permissions' => ['sales-invoice' => ['view', 'create', 'edit', 'delete'], 'items' => ['view'], 'current-stocks' => ['view']],
        ]);
        Permission::query()->firstOrCreate(['name' => 'Inventory viewer'], [
            'description' => 'Read-only device catalog and inventory reports.',
            'permissions' => ['items' => ['view'], 'current-stocks' => ['view'], 'stocks-history' => ['view']],
        ]);
    }
}
