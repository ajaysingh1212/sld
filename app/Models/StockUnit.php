<?php

namespace App\Models;

use App\Enums\ItemType;
use Database\Factories\StockUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property ItemType $item_type */
class StockUnit extends Model
{
    /** @use HasFactory<StockUnitFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['item_type' => ItemType::class, 'purchase_gst_paise' => 'integer', 'purchase_cash_paise' => 'integer', 'cost_paise' => 'integer', 'received_on' => 'date'];
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'item_id');
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
