<?php

namespace Database\Factories;

use App\Models\Activation;
use App\Models\Party;
use App\Models\Role;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Activation> */
class ActivationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'number' => 'ACT-'.strtoupper(Str::random(12)), 'submission_token' => (string) Str::uuid(),
            'party_id' => fn (): int => Party::factory()->create(['user_id' => User::factory()->for(Role::factory())])->business_record_id,
            'role_id' => fn (array $attributes): int => Party::query()->where('business_record_id', $attributes['party_id'])->sole()->user->role_id,
            'stock_unit_id' => fn (array $attributes): int => StockUnit::factory()->create(['holder_party_id' => $attributes['party_id']])->id,
            'claimed_stock_unit_id' => fn (array $attributes): int => $attributes['stock_unit_id'],
            'created_by' => fn (array $attributes): int => Party::query()->where('business_record_id', $attributes['party_id'])->sole()->user_id,
            'updated_by' => fn (array $attributes): int => $attributes['created_by'],
            'status' => 'pending', 'activation_date' => today(), 'expires_on' => today()->addDays(365),
            'customer_name' => fake()->name(), 'customer_phone' => '9876543210', 'vehicle_registration' => 'BR01AB1234',
            'state' => 'Bihar', 'district' => 'Patna', 'city' => 'Patna', 'full_address' => fake()->streetAddress(),
            'documents' => [],
            'device_snapshot' => function (array $attributes): array {
                $unit = StockUnit::query()->with('item')->whereKey($attributes['stock_unit_id'])->firstOrFail();

                return ['name' => $unit->item->name, 'code' => $unit->item->itemProfile?->code,
                    'type' => $unit->item_type->value, 'serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number];
            },
            'dealer_snapshot' => function (array $attributes): array {
                $party = Party::query()->where('business_record_id', $attributes['party_id'])->sole();

                return ['name' => $party->name, 'role' => $party->user?->role?->name, 'phone' => $party->phone, 'state' => 'Bihar'];
            },
            'company_snapshot' => ['name' => 'SLD Test Company'],
        ];
    }
}
