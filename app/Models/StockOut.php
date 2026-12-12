<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\StockOutFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property array<string, mixed> $data
 * @property CarbonInterface $stock_out_date */
class StockOut extends Model
{
    /** @use HasFactory<StockOutFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'stock_out_date' => 'date', 'quantity' => 'integer'];
    }

    /** @param Builder<StockOut> $query
     * @return Builder<StockOut> */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isAdministrator() ? $query : $query->where(fn (Builder $query) => $query->where('created_by', $user->id)->orWhereIn('user_group_id', $user->groups()->select('user_groups.id')));
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
