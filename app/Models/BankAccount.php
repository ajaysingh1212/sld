<?php

namespace App\Models;

use Database\Factories\BankAccountFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankAccount extends Model
{
    /** @use HasFactory<BankAccountFactory> */
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (BankAccount $account): void {
            $account->balance_paise ??= $account->opening_balance_paise ?? 0;
        });
    }

    protected function casts(): array
    {
        return ['opening_balance_paise' => 'integer', 'balance_paise' => 'integer', 'allow_overdraft' => 'boolean'];
    }

    /** @param Builder<BankAccount> $query
     * @return Builder<BankAccount>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('record', fn (Builder $records) => $records->visibleTo($user));
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'business_record_id');
    }

    /** @return HasMany<BankEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(BankEntry::class);
    }
}
