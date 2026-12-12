<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ReplacementFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonInterface $replacement_date
 * @property array<string, mixed> $old_snapshot
 * @property array<string, mixed> $new_snapshot
 * @property array<string, mixed> $party_snapshot
 * @property array<string, mixed>|null $activation_snapshot
 * @property array{path:string,name:string,mime:string,size:int,sha256:string} $image
 */
class Replacement extends Model
{
    /** @use HasFactory<ReplacementFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['replacement_date' => 'date', 'old_snapshot' => 'array', 'new_snapshot' => 'array', 'party_snapshot' => 'array',
            'activation_snapshot' => 'array', 'image' => 'array', 'sale_amount_paise' => 'integer'];
    }

    /** @param Builder<Replacement> $query
     * @return Builder<Replacement> */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isAdministrator() ? $query : $query->where(fn (Builder $q) => $q->where('created_by', $user->id)
            ->orWhereIn('user_group_id', $user->groups()->select('user_groups.id')));
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<StockUnit, $this> */
    public function oldUnit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class, 'old_stock_unit_id');
    }

    /** @return BelongsTo<StockUnit, $this> */
    public function newUnit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class, 'new_stock_unit_id');
    }
}
