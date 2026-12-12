<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property CarbonInterface $invoice_date
 * @property CarbonInterface|null $due_date
 * @property list<array{path:string,name:string,sha256?:string}>|null $attachments
 * @property array<string,mixed>|null $company_snapshot
 */
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['invoice_date' => 'date', 'due_date' => 'date', 'total_paise' => 'integer', 'paid_paise' => 'integer', 'attachments' => 'array', 'company_snapshot' => 'array'];
    }

    /** @param Builder<Invoice> $query
     * @return Builder<Invoice>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->isAdministrator() ? $query : $query->where(fn (Builder $query) => $query->where('created_by', $user->id)->orWhereIn('user_group_id', $user->groups()->select('user_groups.id')));
    }

    /** @return BelongsTo<PurchaseDocument, $this> */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(PurchaseDocument::class, 'source_document_id');
    }

    /** @return HasMany<PurchaseDocument, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseDocument::class)->where('module', 'purchase-return')->where('status', 'posted');
    }

    /** @return HasMany<PurchaseDocument, $this> */
    public function salesReturns(): HasMany
    {
        return $this->hasMany(PurchaseDocument::class)->where('module', 'sales-return')->where('status', 'posted');
    }

    public function outstanding(): int
    {
        return $this->total_paise - $this->paid_paise - $this->returned_paise;
    }

    public function paymentStatus(): string
    {
        return $this->outstanding() < 0 ? ($this->kind === 'sale' ? 'Customer credit' : 'Supplier credit') : ($this->outstanding() === 0 ? 'Settled' : ($this->paid_paise >= $this->total_paise ? 'Paid' : ($this->paid_paise > 0 ? 'Partially paid' : 'Unpaid')));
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

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->where('quantity', '>', 0);
    }

    /** @return HasMany<Replacement, $this> */
    public function replacements(): HasMany
    {
        return $this->hasMany(Replacement::class);
    }

    /** @return HasMany<InvoicePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class);
    }
}
