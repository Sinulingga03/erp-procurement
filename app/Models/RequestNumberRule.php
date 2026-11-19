<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestNumberRule extends Model
{
    protected $fillable = [
        'format_key',
        'company_code',
        'vessel_code',
        'customer_id',
        'vessel_id',
        'confidence',
        'evidence_count',
        'source',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'confidence' => 'float',
        'evidence_count' => 'integer',
        'is_active' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }
}
