<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PriceOption extends Model
{
    protected $fillable = [
        'request_item_id',
        'kind',
        'label',
        'vendor_id',
        'brand',
        'availability',
        'cost_price',
        'currency_code',
        'exchange_rate',
        'foreign_price',
        'price_includes_tax',
        'tax_rate_id',
        'discount_pct',
        'lead_time_days',
        'lead_time_unit',
        'valid_until',
        'note',
        'source',
        'is_selected',
        'created_by',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'exchange_rate' => 'decimal:4',
        'foreign_price' => 'decimal:2',
        'discount_pct' => 'decimal:2',
        'price_includes_tax' => 'boolean',
        'lead_time_days' => 'integer',
        'lead_time_unit' => 'string',
        'valid_until' => 'date:Y-m-d',
        'is_selected' => 'boolean',
    ];

    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(RequestItem::class);
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function effectiveIdrCost(): float
    {
        return (float) $this->cost_price;
    }

    public function originalPrice(): float
    {
        $code = strtoupper((string) ($this->currency_code ?: 'IDR'));

        if ($code === 'IDR') {
            return (float) $this->cost_price;
        }

        if ($this->foreign_price !== null) {
            return (float) $this->foreign_price;
        }

        return $this->effectiveIdrCost() / max(0.0001, (float) ($this->exchange_rate ?: 1));
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->where('kind', 'price_option_attachment');
    }
}
