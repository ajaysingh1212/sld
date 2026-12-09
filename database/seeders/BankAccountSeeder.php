<?php

namespace Database\Seeders;

use App\Models\BusinessRecord;
use App\Models\User;
use Illuminate\Database\Seeder;

class BankAccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $owner = User::query()->whereHas('role', fn ($roles) => $roles->where('system_key', 'super-admin'))->first();
        if ($owner) {
            BusinessRecord::query()->firstOrCreate(['module' => 'bank-accounts', 'reference' => 'CASH-ACCOUNT', 'created_by' => $owner->id], ['name' => 'Cash account', 'record_date' => today(), 'status' => 'posted', 'updated_by' => $owner->id]);
        }
    }
}
