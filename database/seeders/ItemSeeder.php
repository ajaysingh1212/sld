<?php

namespace Database\Seeders;

class ItemSeeder extends SldSeeder
{
    public function run(): void
    {
        foreach ([
            ['fuel', 'SLD Fuel Controller', 300000, 100000, 400000, 100000],
            ['electric', 'SLD EV Controller', 350000, 50000, 450000, 50000],
            ['cng', 'SLD CNG Controller', 250000, 50000, 350000, 50000],
        ] as [$type, $name, $purchaseGst, $purchaseCash, $salesGst, $salesCash]) {
            $code = 'SLD-'.strtoupper($type).'-001';
            $record = $this->record('items', $code, $name, [], $this->actor('company'));
            $profile = $record->itemProfile()->sole();
            if (! $record->wasRecentlyCreated) {
                continue;
            }
            $profile->update([
                'code' => $code, 'serial_tracking' => true, 'brand' => 'SLD', 'model_number' => strtoupper($type).'-2026', 'hsn' => '90328990',
                'purchase_gst_paise' => $purchaseGst, 'purchase_cash_paise' => $purchaseCash, 'purchase_total_paise' => $purchaseGst + $purchaseCash,
                'sales_gst_paise' => $salesGst, 'sales_cash_paise' => $salesCash, 'sales_total_paise' => $salesGst + $salesCash,
            ]);
        }
    }
}
