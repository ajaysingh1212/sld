<?php

namespace App\Actions\Inventory;

use App\Models\Activation;
use App\Models\Activity;
use App\Models\BusinessRecord;
use App\Models\Party;
use App\Models\Replacement;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PostReplacement
{
    public function __construct(private ReplacementSource $source) {}

    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data): Replacement
    {
        abort_unless($actor->hasModulePermission('replacement', 'create'), 403);
        $path = null;
        try {
            $replacement = DB::transaction(function () use ($actor, $data, &$path): Replacement {
                $previous = Replacement::query()->where('submission_token', $data['submission_token'])->first();
                if ($previous) {
                    abort_unless($previous->created_by === $actor->id && $previous->old_stock_unit_id === (int) $data['old_stock_unit_id']
                        && $previous->new_stock_unit_id === (int) $data['new_stock_unit_id'], 403);

                    return $previous;
                }
                $old = StockUnit::query()->findOrFail((int) $data['old_stock_unit_id']);
                $initial = $this->source->resolve($actor, $old);
                $invoice = $initial['invoice']->newQuery()->lockForUpdate()->findOrFail($initial['invoice']->id);
                $itemIds = StockUnit::query()->whereIn('id', [$old->id, $data['new_stock_unit_id']])->pluck('item_id')->unique()->sort()->values()->all();
                BusinessRecord::query()->whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()->get();
                if ($initial['activation']) {
                    Activation::query()->whereKey($initial['activation']->id)->lockForUpdate()->firstOrFail();
                }
                $units = StockUnit::query()->whereIn('id', [$old->id, $data['new_stock_unit_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $old = $units->get((int) $data['old_stock_unit_id']);
                $new = $units->get((int) $data['new_stock_unit_id']);
                if (! $old || ! $new || $old->id === $new->id || $old->item_type->value !== $data['item_type'] || $new->item_type !== $old->item_type) {
                    throw ValidationException::withMessages(['new_stock_unit_id' => 'Select a different device of the same item type.']);
                }
                $context = $this->source->resolve($actor, $old, true);
                if ($context['invoice']->id !== $invoice->id || ! hash_equals($context['details']['fingerprint'], $data['source_fingerprint'])) {
                    throw ValidationException::withMessages(['source_fingerprint' => 'The sale, activation or serial ownership changed. Search the original serial again and review the updated details.']);
                }
                if (! StockUnit::query()->heldBy($actor)->whereKey($new->id)->where('status', 'in_stock')->lockForUpdate()->first()
                    || $new->activationClaim()->lockForUpdate()->first() !== null) {
                    throw ValidationException::withMessages(['new_stock_unit_id' => 'The replacement serial is no longer available in your own stock.']);
                }
                foreach ([$old, $new] as $unit) {
                    if ($unit->movements()->whereDate('movement_date', '>', $data['replacement_date'])->exists()) {
                        throw ValidationException::withMessages(['replacement_date' => 'Replacement cannot be dated before the latest selected serial movement.']);
                    }
                }
                if ($data['replacement_date'] < $invoice->invoice_date->toDateString()) {
                    throw ValidationException::withMessages(['replacement_date' => 'Replacement cannot be before the original invoice date.']);
                }
                $file = $data['image'] ?? null;
                if (! $file instanceof UploadedFile || trim($data['reason'] ?? '') === '') {
                    throw ValidationException::withMessages(['image' => 'A device image and replacement reason are required.']);
                }
                if ($path === null) {
                    $path = $file->store('replacement-images', 'local');
                    if ($path === false) {
                        throw ValidationException::withMessages(['image' => 'The device image could not be saved. Please retry.']);
                    }
                }
                $holder = Party::query()->where('user_id', $actor->id)->value('business_record_id');
                $party = $context['details']['party'];
                $number = 'RPL-'.strtoupper(Str::random(12));
                $oldSnapshot = $this->source->device($old);
                $newSnapshot = $this->source->device($new);
                $record = $this->record($actor, 'replacement', $number, $new, $party['id'], $data['replacement_date'], $invoice->user_group_id);
                $this->movement($record, $new, -1, $new->holder_party_id, $new->cost_paise);
                if ($old->status === 'in_stock') {
                    $oldOut = $this->record($actor, 'replacement-return-out', $number, $old, $party['id'], $data['replacement_date']);
                    $this->movement($oldOut, $old, -1, $old->holder_party_id, $old->cost_paise);
                }
                $incoming = $this->record($actor, 'replacement-transfer-in', $number, $new, $party['id'], $data['replacement_date']);
                $newMovement = $this->movement($incoming, $new, 1, $party['id'], $old->cost_paise);
                $quarantine = $this->record($actor, 'replacement-received', $number, $old, $party['id'], $data['replacement_date']);
                $oldMovement = $this->movement($quarantine, $old, 1, $holder, $old->cost_paise);
                $new->update(['holder_party_id' => $party['id'], 'purchase_gst_paise' => $old->purchase_gst_paise,
                    'purchase_cash_paise' => $old->purchase_cash_paise, 'cost_paise' => $old->cost_paise, 'received_on' => $data['replacement_date']]);
                $old->update(['status' => 'replacement', 'holder_party_id' => $holder, 'received_on' => $data['replacement_date']]);
                $replacement = Replacement::query()->create([
                    'number' => $number, 'submission_token' => $data['submission_token'], 'created_by' => $actor->id,
                    'user_group_id' => $invoice->user_group_id, 'invoice_id' => $invoice->id, 'party_id' => $party['id'],
                    'old_stock_unit_id' => $old->id, 'new_stock_unit_id' => $new->id, 'item_type' => $data['item_type'],
                    'activation_id' => $context['activation']?->id, 'previous_replacement_id' => $context['previous']?->id,
                    'record_id' => $record->id, 'new_received_movement_id' => $newMovement->id, 'old_received_movement_id' => $oldMovement->id,
                    'replacement_date' => $data['replacement_date'], 'reason' => trim($data['reason']),
                    'old_snapshot' => $oldSnapshot, 'new_snapshot' => $newSnapshot, 'party_snapshot' => $party,
                    'activation_snapshot' => $context['details']['activation'], 'sale_amount_paise' => $context['details']['sale']['amount_paise'],
                    'image' => ['path' => $path, 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType(),
                        'size' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath())], 'status' => 'posted',
                ]);
                if ($context['activation']) {
                    $activation = $context['activation'];
                    $before = $activation->toArray();
                    $activation->update(['status' => 'replaced', 'claimed_stock_unit_id' => null, 'updated_by' => $actor->id, 'revision' => $activation->revision + 1]);
                    Activity::record($actor, 'Activation device replaced', $activation, $before, ['replacement_id' => $replacement->id, 'new_serial' => $new->serial_number]);
                }
                $invoice->increment('revision');
                Activity::record($actor, 'Replacement posted', $replacement, null, $replacement->toArray());

                return $replacement;
            }, 3);
            if ($path && $path !== $replacement->image['path']) {
                Storage::disk('local')->delete($path);
            }

            return $replacement;
        } catch (Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                $previous = Replacement::query()->where('submission_token', $data['submission_token'])->where('created_by', $actor->id)->first();
                if ($previous && $previous->old_stock_unit_id === (int) $data['old_stock_unit_id'] && $previous->new_stock_unit_id === (int) $data['new_stock_unit_id']) {
                    return $previous;
                }
                throw ValidationException::withMessages(['old_stock_unit_id' => 'This device was just replaced by another request. Refresh the serial details.']);
            }

            throw $exception;
        }
    }

    private function record(User $actor, string $module, string $number, StockUnit $unit, int $party, string $date, ?int $group = null): BusinessRecord
    {
        return BusinessRecord::query()->create(['module' => $module, 'name' => $number.' · '.$unit->serial_number,
            'reference' => $number, 'record_date' => $date, 'status' => 'posted', 'created_by' => $actor->id,
            'updated_by' => $actor->id, 'user_group_id' => $group, 'party_id' => $party, 'item_id' => $unit->item_id,
            'quantity' => 1, 'rate_paise' => 0, 'total_paise' => 0]);
    }

    private function movement(BusinessRecord $record, StockUnit $unit, int $direction, ?int $holder, int $cost): StockMovement
    {
        return StockMovement::query()->create(['business_record_id' => $record->id, 'stock_unit_id' => $unit->id,
            'direction' => $direction, 'holder_party_id' => $holder, 'cost_paise' => $cost, 'movement_date' => $record->record_date]);
    }
}
