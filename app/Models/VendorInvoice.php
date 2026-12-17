<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class VendorInvoice extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'invoice_number',
        'vendor_id',
        'vendor_po_id',
        'invoice_date',
        'received_date',
        'amount',
        'status',
        'notes',
    ];

    protected $casts = [
        'invoice_date' => 'date:Y-m-d',
        'received_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function vendorPo(): BelongsTo
    {
        return $this->belongsTo(VendorPo::class);
    }

    public function tukarFakturs(): HasMany
    {
        return $this->hasMany(TukarFaktur::class);
    }
}
