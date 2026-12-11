<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\ActivationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonInterface $activation_date
 * @property CarbonInterface $expires_on
 * @property CarbonInterface|null $reviewed_at
 * @property array<string, array{path: string, name: string, mime: string, size: int, sha256: string}> $documents
 * @property array<string, mixed> $device_snapshot
 * @property array<string, mixed> $dealer_snapshot
 * @property array<string, mixed> $company_snapshot
 */
class Activation extends Model
{
    /** @use HasFactory<ActivationFactory> */
    use HasFactory;

    public const DOCUMENTS = ['rc' => 'Vehicle RC', 'aadhaar' => 'Aadhaar', 'pan' => 'PAN', 'dl' => 'Driving licence', 'pollution' => 'Pollution certificate', 'insurance' => 'Insurance', 'image' => 'Vehicle / fitting image'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (Activation $activation): void {
            $activation->expires_on = $activation->activation_date->copy()->addDays(365);
        });
    }

    protected function casts(): array
    {
        return ['activation_date' => 'date', 'expires_on' => 'date', 'reviewed_at' => 'datetime',
            'documents' => 'array', 'device_snapshot' => 'array', 'dealer_snapshot' => 'array', 'company_snapshot' => 'array', 'revision' => 'integer'];
    }

    /** @param Builder<Activation> $query
     * @return Builder<Activation> */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isAdministrator() ? $query : $query->whereIn('party_id', Party::query()->where('user_id', $user->id)->select('business_record_id'));
    }

    public function validity(): string
    {
        if ($this->status !== 'active') {
            return ucfirst($this->status);
        }
        if ($this->activation_date->isAfter(today())) {
            return 'Upcoming';
        }
        if ($this->expires_on->isBefore(today())) {
            return 'Expired';
        }

        return $this->expires_on->isBefore(today()->addDays(31)) ? 'Expiring soon' : 'Active';
    }

    /** @return BelongsTo<Party, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id', 'business_record_id');
    }

    /** @return BelongsTo<StockUnit, $this> */
    public function stockUnit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
