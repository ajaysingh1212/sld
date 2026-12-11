<?php

namespace App\Actions\Inventory;

use App\Models\Activation;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ReviewActivation
{
    public function execute(User $actor, Activation $activation, string $decision, int $revision, ?string $reason = null): Activation
    {
        abort_unless($actor->isAdministrator(), 403);
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);

        return DB::transaction(function () use ($actor, $activation, $decision, $revision, $reason): Activation {
            $activation = Activation::query()->lockForUpdate()->findOrFail($activation->id);
            if (($decision === 'approve' && $activation->status === 'active') || ($decision === 'reject' && $activation->status === 'rejected')) {
                return $activation;
            }
            if ($activation->revision !== $revision || $activation->status !== 'pending') {
                throw ValidationException::withMessages(['revision' => 'This request changed. Reload before reviewing it.']);
            }
            $before = $activation->toArray();
            $unit = StockUnit::query()->lockForUpdate()->findOrFail($activation->stock_unit_id);
            if ($decision === 'approve') {
                if ($unit->holder_party_id !== $activation->party_id || $unit->status !== 'in_stock' || $activation->claimed_stock_unit_id !== $unit->id) {
                    throw ValidationException::withMessages(['stock_unit_id' => 'This serial is no longer reserved in the selected party stock. Approval was stopped.']);
                }
                if (empty($activation->documents['rc']['path']) || ! Storage::disk('local')->exists($activation->documents['rc']['path'])) {
                    throw ValidationException::withMessages(['documents.rc' => 'Upload a readable vehicle RC before approval.']);
                }
                $record = BusinessRecord::query()->create([
                    'module' => 'activation-out', 'name' => 'Device activation · '.$activation->number,
                    'reference' => $activation->number, 'record_date' => today(), 'status' => 'posted',
                    'created_by' => $activation->party->user_id ?? $activation->created_by, 'updated_by' => $actor->id,
                    'party_id' => $activation->party_id, 'item_id' => $unit->item_id,
                    'quantity' => 1, 'rate_paise' => $unit->cost_paise, 'total_paise' => $unit->cost_paise,
                ]);
                StockMovement::query()->create(['business_record_id' => $record->id, 'stock_unit_id' => $unit->id,
                    'holder_party_id' => $activation->party_id, 'direction' => -1, 'cost_paise' => $unit->cost_paise, 'movement_date' => today()]);
                $unit->update(['status' => 'activated']);
                $activation->stock_record_id = $record->id;
            } else {
                if (! $reason || ! trim($reason)) {
                    throw ValidationException::withMessages(['reason' => 'Give a reason when returning an activation request.']);
                }
                $activation->claimed_stock_unit_id = null;
                $activation->rejection_reason = trim($reason);
            }
            $activation->fill(['status' => $decision === 'approve' ? 'active' : 'rejected', 'reviewed_by' => $actor->id,
                'updated_by' => $actor->id, 'reviewed_at' => now(), 'revision' => $activation->revision + 1])->save();
            Activity::record($actor, $decision === 'approve' ? 'Activation approved' : 'Activation rejected', $activation, $before, $activation->toArray());

            return $activation->fresh();
        }, 3);
    }
}
