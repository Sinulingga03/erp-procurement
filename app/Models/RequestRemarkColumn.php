<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RequestRemarkColumn extends Model
{
    protected $fillable = [
        'request_id',
        'position',
        'label',
        'print_on_quotation',
        'print_order',
        'print_label',
    ];

    protected $casts = [
        'position' => 'integer',
        'print_on_quotation' => 'boolean',
        'print_order' => 'integer',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function itemRemarks(): HasMany
    {
        return $this->hasMany(RequestItemRemark::class, 'column_id');
    }
}
