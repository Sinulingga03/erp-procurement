<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRate extends Model
{
    protected $fillable = [
        'name',
        'rate',
        'active',
        'valid_from',
        'valid_to',
    ];

    protected $casts = [
        'rate' => 'decimal:4',
        'active' => 'boolean',
        'valid_from' => 'date:Y-m-d',
        'valid_to' => 'date:Y-m-d',
    ];
}
