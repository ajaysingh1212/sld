<?php

namespace App\Models;

use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['serial_tracking' => 'boolean', 'purchase_gst_paise' => 'integer', 'purchase_cash_paise' => 'integer', 'purchase_total_paise' => 'integer', 'sales_gst_paise' => 'integer', 'sales_cash_paise' => 'integer', 'sales_total_paise' => 'integer'];
    }

    public static function generateCode(): string
    {
        do {
            $letters = '';
            for ($index = 0; $index < 5; $index++) {
                $letters .= chr(random_int(65, 90));
            }
            $code = 'IT-'.$letters.str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } while (static::query()->where('code', $code)->exists());

        return $code;
    }

    /** @return BelongsTo<BusinessRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(BusinessRecord::class, 'business_record_id');
    }

    /** @return HasMany<StockUnit, $this> */
    public function stockUnits(): HasMany
    {
        return $this->hasMany(StockUnit::class, 'item_id', 'business_record_id');
    }
}
