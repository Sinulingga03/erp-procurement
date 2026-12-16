<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Activitylog\LogOptions;

class QuotationRevision extends Model
{
    use LogsActivity;

    protected $fillable = [
            'quotation_id',
            'revision_number',
            'company_id',
            'pic_id',
            'revision_date',
            'revision_reason',
            'changes_summary',
            'status',
            'tax_mode',
            'tax_rate_id',
            'tax_rate_snapshot',
            'subtotal',
            'tax_amount',
            'total',
            'print_remark_columns',
            'approved_by',
            'approved_at',
            'return_reason',
        ];

        protected $casts = [
            'revision_date' => 'date:Y-m-d',
            'changes_summary' => 'array',
            'tax_mode' => 'string',
            'tax_rate_snapshot' => 'decimal:4',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'print_remark_columns' => 'array',
            'approved_at' => 'datetime',
        ];

        public function getActivitylogOptions(): LogOptions
        {
            return LogOptions::defaults()
                ->logFillable()
                ->logOnlyDirty()
                ->dontSubmitEmptyLogs();
        }

        public function quotation(): BelongsTo
        {
            return $this->belongsTo(Quotation::class);
        }

        public function company(): BelongsTo
        {
            return $this->belongsTo(Company::class);
        }

        public function pic(): BelongsTo
        {
            return $this->belongsTo(User::class, 'pic_id');
        }

        public function taxRate(): BelongsTo
        {
            return $this->belongsTo(TaxRate::class);
        }

        public function approvedBy(): BelongsTo
        {
            return $this->belongsTo(User::class, 'approved_by');
        }

        public function items(): HasMany
        {
            return $this->hasMany(QuotationItem::class, 'quotation_revision_id');
        }
}