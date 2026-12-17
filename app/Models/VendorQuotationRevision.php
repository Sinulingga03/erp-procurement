<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class VendorQuotationRevision extends Model
{
    use LogsActivity;

    protected $fillable = [
        'vendor_quotation_id',
        'revision_number',
        'revision_date',
        'total_amount',
        'revision_reason',
    ];

    protected $casts = [
        'revision_date' => 'date:Y-m-d',
        'total_amount' => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function vendorQuotation(): BelongsTo
    {
        return $this->belongsTo(VendorQuotation::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VendorQuotationItem::class, 'vendor_quotation_revision_id');
    }
}
