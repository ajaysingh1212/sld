<?php

namespace Database\Seeders;

use App\Models\BankAccount;

class BankingSeeder extends SldSeeder
{
    public function run(): void
    {
        $this->record('cost-centers', 'SLD-COST-BIHAR', 'Bihar operations');
        $this->record('sub-cost-centers', 'SLD-COST-PATNA', 'Patna sales office');
        foreach ([
            ['SLD-BANK-OPERATIONS', 'SLD Operations - SBI', 100000000, '10000012345', 'SBIN0000001'],
            ['SLD-CASH', 'SLD Cash Account', 5000000, null, null],
        ] as [$reference, $name, $opening, $number, $ifsc]) {
            $record = $this->record('bank-accounts', $reference, $name, ['rate_paise' => $opening, 'total_paise' => $opening]);

            $profile = BankAccount::query()->where('business_record_id', $record->id)->sole();
            if ($record->wasRecentlyCreated && $number !== null) {
                $profile->update(['account_number' => $number, 'ifsc' => $ifsc]);
            }
        }
    }
}
