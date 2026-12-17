<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Company extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'type',
        'address',
        'npwp',
        'bank_accounts',
        'logo',
        'kop_surat',
        'numbering_formats',
        'is_active',
    ];

    protected $casts = [
        'bank_accounts' => 'array',
        'numbering_formats' => 'array',
        'is_active' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function vendors(): HasMany
    {
        return $this->hasMany(Vendor::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(Request::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function vendorPos(): HasMany
    {
        return $this->hasMany(VendorPo::class);
    }

    public function tukarFakturs(): HasMany
    {
        return $this->hasMany(TukarFaktur::class);
    }

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }

    public function customerInvoices(): HasMany
    {
        return $this->hasMany(CustomerInvoice::class);
    }

    public function documentCounters(): HasMany
    {
        return $this->hasMany(DocumentCounter::class);
    }
}
