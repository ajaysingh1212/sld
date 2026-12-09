<?php

namespace Database\Seeders;

class PayoutSeeder extends SldSeeder
{
    public function run(): void
    {
        $this->payment('payout', 'SLD-PAYOUT-001', 'SLD-PUR-CENTRAL', 60000);
        $this->payment('payout', 'SLD-PAYOUT-002', 'SLD-PUR-CENTRAL', 40000);
        $this->payment('payout', 'SLD-PAYOUT-003', 'SLD-PUR-COMPANY', 22000);
        $this->payment('payout', 'SLD-PAYOUT-004', 'SLD-PE-CONVERTED', 11000);
    }
}
