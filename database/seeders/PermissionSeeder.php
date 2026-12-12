<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        Permission::query()->firstOrCreate(['name' => 'Activation requests and reports'], [
            'description' => 'Submit activation requests and view the party activation report. Approval and edits remain administrator-only.',
            'permissions' => ['activation' => ['view', 'create'], 'activation-report' => ['view']],
        ]);
        Permission::query()->firstOrCreate(['name' => 'Replacements and replacement inventory'], [
            'description' => 'Inspect sold devices, post serial replacements and view received replacement inventory.',
            'permissions' => ['replacement' => ['view', 'create'], 'replacement-items' => ['view']],
        ]);
        Permission::query()->firstOrCreate(['name' => 'Sales operations'], [
            'description' => 'Sales invoice operations with party, catalog and stock visibility.',
            'permissions' => ['sales-invoice' => ['view', 'create', 'edit', 'delete'], 'parties' => ['view'], 'items' => ['view'], 'current-stocks' => ['view']],
        ]);
        Permission::query()->firstOrCreate(['name' => 'Inventory viewer'], [
            'description' => 'Read-only item catalog, current stock, stock history and party stock.',
            'permissions' => ['items' => ['view'], 'current-stocks' => ['view'], 'stocks-history' => ['view'], 'party-stocks-check' => ['view']],
        ]);
    }
}
