<?php

namespace App\Actions\Inventory;

use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Party;
use App\Models\StockMovement;
use App\Models\StockOut;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PostStockOut
{
    /** @param array{submission_token:string, stock_out_date:string, notes?:?string, lines:list<array{item_id:int, item_type:string, quantity:int, stock_unit_ids:list<int>}>} $data */
    public function execute(User $actor, array $data): StockOut
    {
        abort_unless($actor->hasModulePermission('special-stocks-out', 'create'), 403);

        return DB::transaction(function () use ($actor, $data): StockOut {
            User::query()->whereKey($actor->id)->lockForUpdate()->sole();
            $existing = StockOut::query()->where('submission_token', $data['submission_token'])->first();
            if ($existing) {
                abort_unless($existing->created_by === $actor->id, 403);

                return $existing;
            }
            $ids = array_column($data['lines'], 'stock_unit_ids');
            $ids = array_merge(...$ids);
            if (count($ids) !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['lines' => 'A serial can appear only once in a stock-out entry.']);
            }
            sort($ids);
            $units = StockUnit::query()->heldBy($actor)->available()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->with('item.itemProfile')->get()->keyBy('id');
            if ($units->count() !== count($ids)) {
                throw ValidationException::withMessages(['lines' => 'Some serials are no longer available in your stock. Reload and select again.']);
            }
            $itemGroups = $units->pluck('item.user_group_id')->unique();
            $selfParty = Party::query()->where('user_id', $actor->id)->first();
            $group = $selfParty ? $selfParty->record->user_group_id : ($itemGroups->count() === 1 ? $itemGroups->first() : null);
            $entry = StockOut::query()->create([
                'number' => 'SO-'.strtoupper(Str::random(12)), 'submission_token' => $data['submission_token'],
                'created_by' => $actor->id, 'user_group_id' => $group, 'stock_out_date' => $data['stock_out_date'], 'quantity' => count($ids), 'data' => [],
            ]);
            $lines = [];
            foreach ($data['lines'] as $index => $line) {
                $selected = collect($line['stock_unit_ids'])->map(fn ($id) => $units[$id]);
                if ($selected->count() !== (int) $line['quantity'] || $selected->contains(fn ($unit) => $unit->item_id !== (int) $line['item_id'] || $unit->item_type->value !== $line['item_type'])) {
                    throw ValidationException::withMessages(['lines.'.$index.'.stock_unit_ids' => 'Select exactly the requested quantity of serials belonging to this item and type.']);
                }
                foreach ($selected as $unit) {
                    if ($unit->activationClaim()->lockForUpdate()->first() !== null || $unit->received_on->toDateString() > $data['stock_out_date'] || $unit->movements()->whereDate('movement_date', '>', $data['stock_out_date'])->exists()) {
                        throw ValidationException::withMessages(['lines.'.$index.'.stock_unit_ids' => 'Reserved serials cannot leave stock. The date must not precede receipt or the latest movement.']);
                    }
                }
                $first = $selected->first();
                $item = $first->item;
                $record = BusinessRecord::query()->create([
                    'module' => 'special-stocks-out', 'name' => $entry->number.' · '.$item->name, 'reference' => $entry->number,
                    'record_date' => $data['stock_out_date'], 'status' => 'posted', 'created_by' => $actor->id, 'updated_by' => $actor->id,
                    'user_group_id' => $group ?? $item->user_group_id, 'item_id' => $item->id, 'quantity' => $selected->count(), 'notes' => $data['notes'] ?? null,
                    'rate_paise' => 0, 'total_paise' => 0,
                ]);
                $serials = [];
                foreach ($selected as $unit) {
                    $serials[] = ['id' => $unit->id, 'serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number, 'holder_party_id' => $unit->holder_party_id, 'holder_name' => ($unit->holder_party_id ? BusinessRecord::withTrashed()->find($unit->holder_party_id)?->name : 'Central stock'), 'source_record_id' => $unit->source_record_id, 'received_on' => $unit->received_on->toDateString(), 'cost_paise' => $unit->cost_paise];
                    StockMovement::query()->create(['business_record_id' => $record->id, 'stock_unit_id' => $unit->id, 'holder_party_id' => $unit->holder_party_id, 'direction' => -1, 'cost_paise' => $unit->cost_paise, 'movement_date' => $data['stock_out_date']]);
                    $unit->update(['status' => 'out']);
                }
                $lines[] = ['record_id' => $record->id, 'item_id' => $item->id, 'item_name' => $item->name, 'code' => $item->itemProfile?->code, 'item_type' => $line['item_type'], 'quantity' => $selected->count(), 'serials' => $serials];
            }
            $entry->update(['user_group_id' => $group, 'data' => [
                'lines' => $lines, 'notes' => $data['notes'] ?? null,
                'actor' => ['id' => $actor->id, 'name' => $actor->name, 'email' => $actor->email, 'role' => $actor->role?->name],
                'posted_at' => now()->toIso8601String(),
            ]]);
            Activity::record($actor, 'Special stock out posted', $entry, null, $entry->toArray());

            return $entry;
        }, 3);
    }
}
