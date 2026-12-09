<?php

namespace Database\Seeders;

class PaymentInSeeder extends SldSeeder
{
    public function run(): void
    {
        $this->payment('payment-in', 'SLD-RECEIPT-001', 'SLD-SALE-COMPANY', 84000);
        $this->payment('payment-in', 'SLD-RECEIPT-002', 'SLD-SALE-CNF', 30000);
        $this->payment('payment-in', 'SLD-RECEIPT-003', 'SLD-SALE-CNF', 30000);
        $this->payment('payment-in', 'SLD-RECEIPT-004', 'SLD-SALE-DISTRIBUTOR', 70000);
        $this->payment('payment-in', 'SLD-RECEIPT-005', 'SLD-SALE-DEALER', 21000);
        $this->payment('payment-in', 'SLD-RECEIPT-006', 'SLD-SALE-RETAIL', 28000, 'SLD-CASH');
    }
}
