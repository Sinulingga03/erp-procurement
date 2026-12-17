<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class VendorQuotation extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'quotation_number',
        'vendor_id',
        'vendor_pr_id',
        'quotation_date',
        'status',
        'current_revision',
    ];

    protected $casts = [
        'quotation_date' => 'date:Y-m-d',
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

    public function vendorPr(): BelongsTo
    {
        return $this->belongsTo(VendorPr::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(VendorQuotationRevision::class);
    }

    public function currentRevision(): HasMany
    {
        return $this->hasMany(VendorQuotationRevision::class)
            ->where('revision_number', $this->current_revision);
    }
}
