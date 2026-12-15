<?php

namespace App\Models;

use Database\Factories\PartyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Party extends Model
{
    /** @use HasFactory<PartyFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $guarded = [];

    /** @return array{payable: int, receivable: int} */
    public function financialSummary(User $user): array
    {
        $rows = Invoice::query()->visibleTo($user)->where('party_id', $this->business_record_id)
            ->select('kind')->selectRaw('SUM(total_paise) as invoice_total, SUM(paid_paise) as paid_total, SUM(returned_paise) as returned_total')->groupBy('kind')->get();
        $balances = ['payable' => 0, 'receivable' => 0];
        foreach ($rows as $row) {
            $key = $row->kind === 'purchase' ? 'payable' : 'receivable';
            $balances[$key] = (int) $row->getAttribute('invoice_total') - (int) $row->getAttribute('paid_total') - (int) $row->getAttribute('returned_total');
        }

        return $balances;
    }

    public static function generateReference(): string
    {
        do {
            $letters = '';
            for ($index = 0; $index < 5; $index++) {
                $letters .= chr(random_int(65, 90));
            }
            $reference = 'ET-'.$letters.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('reference', $reference)->exists()
            || BusinessRecord::withTrashed()->where('module', 'parties')->where('reference', $reference)->exists());

        return $reference;
    }

    protected function casts(): array
    {
        return ['contacts' => 'array', 'opening_balance_paise' => 'integer', 'credit_limit_paise' => 'integer', 'credit_days' => 'integer', 'opening_balance_date' => 'date'];
    }

    /** @param Builder<Party> $query
     * @return Builder<Party>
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

    /** @return BelongsTo<BusinessRecord, $this> */
    public function partyGroup(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'party_group_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
