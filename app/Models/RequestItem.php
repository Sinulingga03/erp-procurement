<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RequestItem extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'request_id',
        'pic_id',
        'line_no',
        'name_raw',
        'item_id',
        'sub_line',
        'quantity',
        'unit_id',
        'spec',
        'notes',
        'availability',
        'lead_time',
        'lead_time_unit',
        'needs_review',
        'version',
        'return_marked',
        'return_comment',
        'deleted_reason',
        'deleted_by',
    ];

    protected $casts = [
        'quantity' => 'decimal:2',
        'line_no' => 'integer',
        'needs_review' => 'boolean',
        'return_marked' => 'boolean',
        'version' => 'integer',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function remarks(): HasMany
    {
        return $this->hasMany(RequestItemRemark::class);
    }

    public function priceOptions(): HasMany
    {
        // Urutan deterministik: tanpa ORDER BY, MySQL memakai index
        // (request_item_id, is_selected) dan mengembalikan baris terpilih
        // paling akhir, sehingga opsi "melompat" tiap kali sumber harga diganti.
        return $this->hasMany(PriceOption::class)->orderBy('id');
    }

    public function selectedPriceOption(): HasMany
    {
        return $this->hasMany(PriceOption::class)->where('is_selected', true);
    }
}
