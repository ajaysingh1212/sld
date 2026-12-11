<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class ActivationSeeder extends Seeder
{
    public function run(): void
    {
        Permission::query()->firstOrCreate(['name' => 'Activation requests and reports'], [
            'description' => 'Submit activation requests and view the party activation report. Approval and edits remain administrator-only.',
            'permissions' => ['activation' => ['view', 'create'], 'activation-report' => ['view']],
        ]);
    }
}
