<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class VendorPo extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'po_number',
        'company_id',
        'vendor_id',
        'vendor_quotation_id',
        'customer_po_id',
        'po_date',
        'top_days',
        'status',
        'total_amount',
        'notes',
    ];

    protected $casts = [
        'po_date' => 'date:Y-m-d',
        'top_days' => 'integer',
        'total_amount' => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vendorQuotation(): BelongsTo
    {
        return $this->belongsTo(VendorQuotation::class);
    }

    public function customerPo(): BelongsTo
    {
        return $this->belongsTo(CustomerPo::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VendorPoItem::class);
    }

    public function vendorInvoices(): HasMany
    {
        return $this->hasMany(VendorInvoice::class);
    }

    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }
}
