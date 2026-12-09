<?php

namespace Database\Seeders;

class PurchaseSeeder extends SldSeeder
{
    public function run(): void
    {
        $this->purchase('SLD-PUR-CENTRAL', 'super-admin', 20, 6);
        $this->purchase('SLD-PUR-COMPANY', 'company', 2, 5);
    }
}
