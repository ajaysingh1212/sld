<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\PurchaseDocumentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property array<string,mixed> $data
 * @property array<string,mixed>|null $company_snapshot
 * @property CarbonInterface $document_date
 */
class PurchaseDocument extends Model
{
    /** @use HasFactory<PurchaseDocumentFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'company_snapshot' => 'array', 'document_date' => 'date', 'total_paise' => 'integer'];
    }

    /** @param Builder<PurchaseDocument> $query
     * @return Builder<PurchaseDocument> */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isAdministrator() ? $query : $query->where(fn (Builder $q) => $q->where('created_by', $user->id)->orWhereIn('user_group_id', $user->groups()->select('user_groups.id')));
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'credit_note_id');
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
}
