<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestItemRemark extends Model
{
    protected $fillable = [
        'request_item_id',
        'column_id',
        'value',
        'print_on_quotation',
    ];

    protected $casts = [
        'print_on_quotation' => 'boolean',
    ];

    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(RequestItem::class);
    }

    public function column(): BelongsTo
    {
        return $this->belongsTo(RequestRemarkColumn::class, 'column_id');
    }
}
