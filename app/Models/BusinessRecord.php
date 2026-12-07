<?php

namespace App\Models;

use Database\Factories\BusinessRecordFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property-read BusinessRecord|null $item
 *  @property-read BusinessRecord|null $party
 */
class BusinessRecord extends Model
{
    /** @use HasFactory<BusinessRecordFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['record_date' => 'date', 'quantity' => 'integer', 'rate_paise' => 'integer', 'total_paise' => 'integer'];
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
}
