<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorPrItem extends Model
{
    protected $fillable = [
        'vendor_pr_id',
        'item_id',
        'quantity',
        'specs',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
    ];

    public function vendorPr(): BelongsTo
    {
        return $this->belongsTo(VendorPr::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
