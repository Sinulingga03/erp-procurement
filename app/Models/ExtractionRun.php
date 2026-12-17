<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExtractionRun extends Model
{
    protected $fillable = [
        'request_id',
        'attachment_id',
        'method',
        'parser_version',
        'status',
        'raw_output',
        'field_confidence',
        'duration_ms',
        'error',
    ];

    protected $casts = [
        'raw_output' => 'array',
        'field_confidence' => 'array',
        'duration_ms' => 'integer',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }
}
