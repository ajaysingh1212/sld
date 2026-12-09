<?php

namespace Database\Seeders;

class SmartPurchaseSeeder extends SldSeeder
{
    public function run(): void
    {
        $this->plan('smart-purchase', 'SLD-SP-DRAFT', 12, 1);
        $this->plan('smart-purchase', 'SLD-SP-CONVERTED', 2, 4, true);
    }
}
