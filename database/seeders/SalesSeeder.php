<?php

namespace Database\Seeders;

class SalesSeeder extends SldSeeder
{
    public function run(): void
    {
        $this->sale('SLD-SALE-COMPANY', 'super-admin', 'SLD-PARTY-COMPANY', 12, 5);
        $this->sale('SLD-SALE-CNF', 'company', 'SLD-PARTY-CNF', 8, 4);
        $this->sale('SLD-SALE-DISTRIBUTOR', 'cnf', 'SLD-PARTY-DISTRIBUTOR', 5, 3);
        $this->sale('SLD-SALE-DEALER', 'distributor', 'SLD-PARTY-DEALER', 3, 2);
        $this->sale('SLD-SALE-RETAIL', 'dealer', 'SLD-PARTY-RETAIL', 2, 1);
    }
}
