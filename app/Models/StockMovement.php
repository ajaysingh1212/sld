<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonInterface $movement_date */
class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['direction' => 'integer', 'cost_paise' => 'integer', 'movement_date' => 'date'];
    }

    /** @return BelongsTo<StockUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(StockUnit::class, 'stock_unit_id');
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'business_record_id');
    }
}
