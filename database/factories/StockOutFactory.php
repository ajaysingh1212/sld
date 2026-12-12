<?php

namespace Database\Factories;

use App\Models\BusinessRecord;
use App\Models\Party;
use App\Models\StockMovement;
use App\Models\StockOut;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<StockOut> */
class StockOutFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'number' => 'SO-'.strtoupper(Str::random(12)), 'submission_token' => (string) Str::uuid(), 'created_by' => User::factory(),
            'stock_out_date' => today()->toDateString(), 'quantity' => 1,
            'data' => function (array $attributes): array {
                $owner = User::query()->whereKey($attributes['created_by'])->firstOrFail();
                $holder = Party::query()->where('user_id', $owner->id)->first()?->business_record_id;
                $item = BusinessRecord::factory()->create(['module' => 'items', 'created_by' => $owner->id, 'updated_by' => $owner->id]);
                $opening = BusinessRecord::factory()->posted()->create(['module' => 'opening-stock', 'item_id' => $item->id, 'created_by' => $owner->id, 'updated_by' => $owner->id, 'quantity' => $attributes['quantity'], 'record_date' => $attributes['stock_out_date']]);
                $record = BusinessRecord::factory()->posted()->create(['module' => 'special-stocks-out', 'name' => $attributes['number'].' · '.$item->name, 'reference' => $attributes['number'], 'item_id' => $item->id, 'created_by' => $owner->id, 'updated_by' => $owner->id, 'quantity' => $attributes['quantity'], 'record_date' => $attributes['stock_out_date']]);
                $units = StockUnit::factory()->state(['item_id' => $item->id, 'source_record_id' => $opening->id, 'holder_party_id' => $holder, 'status' => 'out', 'received_on' => $attributes['stock_out_date']])->createMany($attributes['quantity']);
                foreach ($units as $unit) {
                    foreach ([[$opening->id, 1], [$record->id, -1]] as [$recordId, $direction]) {
                        StockMovement::query()->create(['business_record_id' => $recordId, 'stock_unit_id' => $unit->id, 'holder_party_id' => $holder, 'direction' => $direction, 'cost_paise' => $unit->cost_paise, 'movement_date' => $attributes['stock_out_date']]);
                    }
                }

                return [
                    'lines' => [['record_id' => $record->id, 'item_id' => $item->id, 'item_name' => $item->name, 'code' => $item->itemProfile?->code, 'item_type' => 'electric', 'quantity' => $attributes['quantity'], 'serials' => $units->map(fn ($unit) => ['id' => $unit->id, 'serial_number' => $unit->serial_number, 'rto_serial_number' => null, 'holder_party_id' => $holder, 'received_on' => $unit->received_on->toDateString(), 'source_record_id' => $opening->id, 'cost_paise' => $unit->cost_paise])->all()]],
                    'notes' => 'Demo stock issue', 'actor' => ['id' => $owner->id, 'name' => $owner->name, 'email' => $owner->email, 'role' => $owner->role?->name], 'posted_at' => now()->toIso8601String(),
                ];
            },
        ];
    }
}
