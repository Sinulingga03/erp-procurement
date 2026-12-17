<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Vendor extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'address',
        'npwp',
        'phone',
        'email',
        'default_top_days',
        'contacts',
        'bank_accounts',
        'is_active',
    ];

    protected $casts = [
        'default_top_days' => 'integer',
        'contacts' => 'array',
        'bank_accounts' => 'array',
        'is_active' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function vendorQuotations(): HasMany
    {
        return $this->hasMany(VendorQuotation::class);
    }

    public function vendorPos(): HasMany
    {
        return $this->hasMany(VendorPo::class);
    }

    public function vendorInvoices(): HasMany
    {
        return $this->hasMany(VendorInvoice::class);
    }

    public function tukarFakturs(): HasMany
    {
        return $this->hasMany(TukarFaktur::class);
    }
}
