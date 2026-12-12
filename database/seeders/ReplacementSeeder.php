<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class ReplacementSeeder extends Seeder
{
    public function run(): void
    {
        Permission::query()->firstOrCreate(['name' => 'Replacements and replacement inventory'], [
            'description' => 'Inspect sold devices, post serial replacements and view received replacement inventory.',
            'permissions' => ['replacement' => ['view', 'create'], 'replacement-items' => ['view']],
        ]);
    }
}
