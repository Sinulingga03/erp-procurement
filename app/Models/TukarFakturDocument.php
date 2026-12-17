<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TukarFakturDocument extends Model
{
    protected $fillable = [
        'tukar_faktur_id',
        'document_type',
        'document_name',
        'file_path',
        'is_verified',
    ];

    protected $casts = [
        'is_verified' => 'boolean',
    ];

    public function tukarFaktur(): BelongsTo
    {
        return $this->belongsTo(TukarFaktur::class);
    }
}
