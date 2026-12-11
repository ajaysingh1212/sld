<?php

namespace App\Models;

use Database\Factories\InvoiceLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class InvoiceLine extends Model
{
    /** @use HasFactory<InvoiceLineFactory> */
    use HasFactory;

    protected $guarded = [];

    /** @return BelongsToMany<StockUnit, $this> */
    public function soldUnits(): BelongsToMany
    {
        return $this->belongsToMany(StockUnit::class, 'invoice_stock_allocations')->wherePivot('active', true);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'business_record_id');
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'item_id');
    }
}
