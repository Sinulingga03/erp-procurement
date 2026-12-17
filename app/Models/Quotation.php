<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Quotation extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'quotation_number',
        'request_id',
        'company_id',
        'pic_id',
        'quotation_date',
        'status',
        'current_revision',
        'notes',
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

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(QuotationRevision::class);
    }

    public function currentRevision(): HasMany
    {
        return $this->hasMany(QuotationRevision::class)
            ->where('revision_number', $this->current_revision);
    }
}
