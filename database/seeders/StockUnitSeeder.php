<?php

namespace Database\Seeders;

use App\Actions\Inventory\RecordStockMovement;
use App\Models\BusinessRecord;
use App\Models\Item;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StockUnitSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Sample serial stock is only available outside production.');
        }
        $owner = User::query()->whereHas('role', fn ($roles) => $roles->where('system_key', 'super-admin'))->first();
        if (! $owner) {
            return;
        }
        DB::transaction(function () use ($owner): void {
            if (BusinessRecord::withTrashed()->where('reference', 'DEMO-SERIAL-OPEN')->exists()) {
                return;
            }
            $record = BusinessRecord::query()->create(['module' => 'items', 'name' => 'Demo · Universal serial device', 'reference' => Item::generateCode(), 'record_date' => today(), 'status' => 'posted', 'created_by' => $owner->id, 'updated_by' => $owner->id]);
            $item = $record->itemProfile()->sole();
            $item->update(['code' => $record->reference, 'serial_tracking' => true, 'purchase_gst_paise' => 300000, 'purchase_cash_paise' => 100000, 'purchase_total_paise' => 400000, 'sales_gst_paise' => 400000, 'sales_cash_paise' => 100000, 'sales_total_paise' => 500000]);
            $opening = BusinessRecord::query()->create(['module' => 'opening-stock', 'name' => 'Demo opening serial stock', 'reference' => 'DEMO-SERIAL-OPEN', 'record_date' => today(), 'status' => 'posted', 'created_by' => $owner->id, 'updated_by' => $owner->id, 'item_id' => $record->id, 'quantity' => 3, 'rate_paise' => 400000, 'total_paise' => 1200000]);
            app(RecordStockMovement::class)->execute($opening, $item, [
                ['item_type' => 'fuel', 'serial_number' => 'DEMO-FUEL-001', 'rto_serial_number' => 'DEMO-RTO-001'],
                ['item_type' => 'electric', 'serial_number' => 'DEMO-ELECTRIC-001'],
                ['item_type' => 'cng', 'serial_number' => 'DEMO-CNG-001'],
            ]);
        });
    }
}
