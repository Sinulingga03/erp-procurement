<?php

namespace App\Models;

use App\Services\Items\ItemMasterService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Item extends Model
{
    use LogsActivity, SoftDeletes;

    protected static function booted(): void
    {
        // Nama ternormalisasi selalu ikut nama, dipakai untuk pencocokan anti-duplikat.
        static::saving(function (Item $item): void {
            $normalized = ItemMasterService::normalizeName($item->name);
            $item->normalized_name = $normalized !== '' ? $normalized : null;
        });
    }

    protected $fillable = [
        'code',
        'name',
        'normalized_name',
        'unit_id',
        'category',
        'reference_price',
        'description',
        'is_active',
    ];

    protected $casts = [
        'reference_price' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(RequestItem::class);
    }

    public function quotationItems(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(ItemAlias::class);
    }

    public function customerPoItems(): HasMany
    {
        return $this->hasMany(CustomerPoItem::class);
    }

    public function vendorPrItems(): HasMany
    {
        return $this->hasMany(VendorPrItem::class);
    }

    public function vendorQuotationItems(): HasMany
    {
        return $this->hasMany(VendorQuotationItem::class);
    }

    public function vendorPoItems(): HasMany
    {
        return $this->hasMany(VendorPoItem::class);
    }

    public function goodsReceiptItems(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function deliveryOrderItems(): HasMany
    {
        return $this->hasMany(DeliveryOrderItem::class);
    }

    public function customerInvoiceItems(): HasMany
    {
        return $this->hasMany(CustomerInvoiceItem::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
