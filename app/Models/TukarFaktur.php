<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class TukarFaktur extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'tf_number',
        'company_id',
        'vendor_id',
        'vendor_invoice_id',
        'tf_date',
        'top_days',
        'due_date',
        'due_date_override_reason',
        'status',
        'total_amount',
        'notes',
        'po_sillo',
        'do_sillo',
    ];

    protected $casts = [
        'tf_date' => 'date:Y-m-d',
        'due_date' => 'date:Y-m-d',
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

    public function vendorInvoice(): BelongsTo
    {
        return $this->belongsTo(VendorInvoice::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(TukarFakturDocument::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
