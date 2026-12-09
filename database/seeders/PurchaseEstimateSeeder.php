<?php

namespace Database\Seeders;

class PurchaseEstimateSeeder extends SldSeeder
{
    public function run(): void
    {
        $this->plan('purchase-estimate', 'SLD-PE-DRAFT', 3, 0);
        $this->plan('purchase-estimate', 'SLD-PE-CONVERTED', 1, 3, true);
    }
}
