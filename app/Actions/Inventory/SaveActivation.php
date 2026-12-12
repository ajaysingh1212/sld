<?php

namespace App\Actions\Inventory;

use App\Models\Activation;
use App\Models\Activity;
use App\Models\Party;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SaveActivation
{
    /** @param array<string, mixed> $data */
    public function execute(User $actor, array $data, ?Activation $existing = null): Activation
    {
        abort_unless($existing ? $actor->isAdministrator() : $actor->canRequestActivation(), 403);
        $storedPaths = [];
        try {
            return DB::transaction(function () use ($actor, $data, $existing, &$storedPaths): Activation {
                $activation = null;
                $before = null;
                if ($existing) {
                    $activation = Activation::query()->lockForUpdate()->findOrFail($existing->id);
                    if ($activation->revision !== (int) $data['revision'] || in_array($activation->status, ['rejected', 'replaced'], true)) {
                        throw ValidationException::withMessages(['revision' => 'This activation changed. Reload before editing.']);
                    }
                    $before = $activation->toArray();
                } else {
                    $previous = Activation::query()->where('submission_token', $data['submission_token'])->first();
                    if ($previous) {
                        abort_unless($previous->created_by === $actor->id, 403);

                        return $previous;
                    }
                    $party = Party::query()->whereHas('record')->with(['user.role', 'record'])
                        ->when($actor->isAdministrator(), fn ($query) => $query->where('business_record_id', $data['party_id'])->whereHas('user', fn ($users) => $users->where('role_id', $data['role_id'])),
                            fn ($query) => $query->where('user_id', $actor->id))
                        ->lockForUpdate()->first();
                    if (! $party || ! $party->user || $party->user->role_id === null) {
                        throw ValidationException::withMessages(['party_id' => 'Select a party with a linked login and an assigned role matching the selection.']);
                    }
                    $unit = StockUnit::query()->with(['item.itemProfile', 'item.creator'])->whereKey($data['stock_unit_id'])->lockForUpdate()->first();
                    if (! $unit || $unit->status !== 'in_stock' || $unit->holder_party_id !== $party->business_record_id || $unit->activationClaim()->lockForUpdate()->first()) {
                        throw ValidationException::withMessages(['stock_unit_id' => 'Choose an unreserved serial currently held by this party.']);
                    }
                    $activation = new Activation([
                        'number' => 'ACT-'.strtoupper(Str::random(12)), 'submission_token' => $data['submission_token'],
                        'party_id' => $party->business_record_id, 'role_id' => $party->user->role_id, 'stock_unit_id' => $unit->id,
                        'claimed_stock_unit_id' => $unit->id, 'created_by' => $actor->id, 'status' => 'pending', 'revision' => 1,
                        'device_snapshot' => ['name' => $unit->item->name, 'code' => $unit->item->itemProfile?->code,
                            'brand' => $unit->item->itemProfile?->brand, 'model' => $unit->item->itemProfile?->model_number,
                            'type' => $unit->item_type->value, 'serial_number' => $unit->serial_number, 'rto_serial_number' => $unit->rto_serial_number],
                        'dealer_snapshot' => Arr::only($party->toArray(), ['name', 'reference', 'phone', 'contact_email', 'address_line_1', 'address_line_2', 'state', 'district', 'city', 'pincode', 'gstin'])
                            + ['role' => $party->user->role?->name, 'login_name' => $party->user->name],
                        'company_snapshot' => $unit->item->creator?->company_profile ?: ($party->user->company_profile ?: ($actor->company_profile ?? [])),
                        'documents' => [],
                    ]);
                }
                $documents = $activation->documents ?? [];
                foreach ($data['documents'] ?? [] as $key => $file) {
                    if (! $file instanceof UploadedFile || ! array_key_exists($key, Activation::DOCUMENTS)) {
                        continue;
                    }
                    $path = $file->store('activation-documents', 'local');
                    if ($path === false) {
                        throw ValidationException::withMessages(['documents.'.$key => 'The document could not be saved. Please retry.']);
                    }
                    $storedPaths[] = $path;
                    $documents[$key] = ['path' => $path, 'name' => $file->getClientOriginalName(), 'mime' => $file->getMimeType() ?? 'application/octet-stream',
                        'size' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath())];
                }
                if (empty($documents['rc'])) {
                    throw ValidationException::withMessages(['documents.rc' => 'Vehicle RC is required.']);
                }
                $activation->fill(Arr::only($data, ['activation_date', 'customer_name', 'customer_phone', 'vehicle_registration', 'state', 'district', 'city', 'pincode', 'full_address', 'notes'])
                    + ['documents' => $documents, 'updated_by' => $actor->id]);
                if ($existing) {
                    $activation->revision++;
                }
                $activation->save();
                Activity::record($actor, $existing ? 'Activation updated' : 'Activation requested', $activation, $before, $activation->toArray());
                if (! $existing && $actor->isAdministrator()) {
                    return app(ReviewActivation::class)->execute($actor, $activation, 'approve', $activation->revision);
                }

                return $activation->fresh();
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPaths);
            if ($exception instanceof UniqueConstraintViolationException) {
                $previous = isset($data['submission_token']) ? Activation::query()->where('submission_token', $data['submission_token'])->where('created_by', $actor->id)->first() : null;
                if ($previous) {
                    return $previous;
                }
                throw ValidationException::withMessages(['stock_unit_id' => 'This serial was just reserved by another activation. Reload the stock options.']);
            }

            throw $exception;
        }
    }
}
