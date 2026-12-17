<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class CustomerPo extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'po_number',
        'customer_id',
        'vessel_id',
        'quotation_id',
        'po_date',
        'delivery_due_date',
        'status',
        'total_amount',
        'notes',
    ];

    protected $casts = [
        'po_date' => 'date:Y-m-d',
        'delivery_due_date' => 'date:Y-m-d',
        'total_amount' => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerPoItem::class);
    }

    public function vendorPrs(): HasMany
    {
        return $this->hasMany(VendorPr::class);
    }

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }
}
