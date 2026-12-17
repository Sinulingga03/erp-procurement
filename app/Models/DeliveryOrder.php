<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class DeliveryOrder extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'do_number',
        'is_manual_number',
        'company_id',
        'customer_id',
        'vessel_id',
        'delivery_destination_type',
        'customer_po_id',
        'do_date',
        'status',
        'driver_name',
        'driver_phone',
        'prepared_by_name',
        'recipient_name',
        'signed_do_path',
        'notes',
    ];

    protected $casts = [
        'do_date' => 'date:Y-m-d',
        'is_manual_number' => 'boolean',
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }

    public function customerPo(): BelongsTo
    {
        return $this->belongsTo(CustomerPo::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryOrderItem::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function customerInvoices(): HasMany
    {
        return $this->hasMany(CustomerInvoice::class);
    }
}
