<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\BusinessRecordFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property CarbonInterface $record_date
 *  @property-read BusinessRecord|null $item
 *  @property-read BusinessRecord|null $party
 */
class BusinessRecord extends Model
{
    /** @use HasFactory<BusinessRecordFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::created(function (BusinessRecord $record): void {
            if ($record->module === 'parties') {
                Party::query()->create(['business_record_id' => $record->id, 'name' => $record->name, 'reference' => $record->reference, 'notes' => $record->notes]);
            }
            if ($record->module === 'items') {
                Item::query()->create(['business_record_id' => $record->id, 'code' => 'IT-'.str_pad((string) $record->id, 10, '0', STR_PAD_LEFT)]);
            }
            if ($record->module === 'bank-accounts') {
                BankAccount::query()->create(['business_record_id' => $record->id, 'opening_balance_paise' => $record->rate_paise ?? 0, 'balance_paise' => $record->rate_paise ?? 0]);
            }
        });
    }

    protected function casts(): array
    {
        return ['contacts' => 'array', 'record_date' => 'date', 'quantity' => 'integer', 'rate_paise' => 'integer', 'total_paise' => 'integer'];
    }

    /** @param Builder<BusinessRecord> $query
     * @return Builder<BusinessRecord>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdministrator()) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($user): void {
            $query->where('created_by', $user->id)
                ->orWhereIn('user_group_id', $user->groups()->select('user_groups.id'));
        });
    }

    /** @param Builder<BusinessRecord> $query
     * @return Builder<BusinessRecord>
     */
    public function scopeInventoryItemsFor(Builder $query, User $user): Builder
    {
        $party = Party::query()->where('user_id', $user->id)->first();

        return $query->where('module', 'items')->where(function (Builder $query) use ($user, $party): void {
            $query->where(fn (Builder $owned) => $owned->visibleTo($user));
            if ($party) {
                $query->orWhereHas('stockUnits', fn (Builder $units) => $units->where('holder_party_id', $party->business_record_id));
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<UserGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(UserGroup::class, 'user_group_id');
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(self::class, 'item_id');
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(self::class, 'party_id');
    }

    /** @return HasOne<PurchaseDocument, $this> */
    public function salesReturn(): HasOne
    {
        return $this->hasOne(PurchaseDocument::class, 'credit_note_id')->where('module', 'sales-return')->where('status', 'posted');
    }

    /** @return HasOne<Party, $this> */
    public function partyProfile(): HasOne
    {
        return $this->hasOne(Party::class, 'business_record_id');
    }

    /** @return HasOne<Item, $this> */
    public function itemProfile(): HasOne
    {
        return $this->hasOne(Item::class);
    }

    /** @return HasMany<StockUnit, $this> */
    public function stockUnits(): HasMany
    {
        return $this->hasMany(StockUnit::class, 'item_id');
    }

    /** @return HasMany<StockMovement, $this> */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
