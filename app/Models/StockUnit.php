<?php

namespace App\Models;

use App\Enums\ItemType;
use Carbon\CarbonInterface;
use Database\Factories\StockUnitFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** @property ItemType $item_type
 * @property CarbonInterface $received_on
 */
class StockUnit extends Model
{
    /** @use HasFactory<StockUnitFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return HasOne<Activation, $this> */
    public function activationClaim(): HasOne
    {
        return $this->hasOne(Activation::class, 'claimed_stock_unit_id');
    }

    /** @param Builder<StockUnit> $query
     * @return Builder<StockUnit> */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', 'in_stock')->whereDoesntHave('activationClaim');
    }

    /** @param Builder<StockUnit> $query
     * @return Builder<StockUnit>
     */
    public function scopeHeldBy(Builder $query, User $user, ?int $partyId = null): Builder
    {
        $self = Party::query()->where('user_id', $user->id)->first();
        if ($partyId !== null) {
            abort_unless($user->isAdministrator() || $self?->business_record_id === $partyId || Party::query()->visibleTo($user)->where('business_record_id', $partyId)->exists(), 403);

            return $query->where('holder_party_id', $partyId);
        }
        if ($self) {
            return $query->where('holder_party_id', $self->business_record_id);
        }

        return $query->whereNull('holder_party_id')->whereHas('item', fn (Builder $items) => $items->visibleTo($user));
    }

    protected function casts(): array
    {
        return ['item_type' => ItemType::class, 'purchase_gst_paise' => 'integer', 'purchase_cash_paise' => 'integer', 'cost_paise' => 'integer', 'received_on' => 'date'];
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'item_id');
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
