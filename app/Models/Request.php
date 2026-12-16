<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Request extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'request_number',
        'customer_id',
        'company_id',
        'vessel_id',
        'vessel_name_custom',
        'pic_id',
        'request_date',
        'status',
        'notes',
        'markup_pct',
        'ordered_by',
        'source_attachment_id',
        'extraction_status',
        'version',
        'number_source',
        'number_confidence',
        'number_needs_confirmation',
        'number_conflict_note',
        'number_confirmed_by_source',
        'deleted_reason',
        'deleted_by',
        'unique_request_key',
    ];

    protected static function booted(): void
    {
        static::saving(function (Request $request) {
            $request->unique_request_key = $request->customer_id && $request->request_number
                ? $request->customer_id.':'.$request->request_number
                : null;
        });
    }

    protected $casts = [
        'request_date' => 'date:Y-m-d',
        'extraction_status' => 'string',
        'markup_pct' => 'decimal:2',
        'version' => 'integer',
        'number_confidence' => 'float',
        'number_needs_confirmation' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id');
    }

    /** The polymorphic attachment is the canonical source attachment. */
    public function sourceAttachment(): MorphOne
    {
        return $this->morphOne(Attachment::class, 'attachable')
            ->whereIn('kind', ['pdf_source', 'excel_source', 'source'])
            ->ofMany('id', 'max');
    }

    /** Lampiran tambahan yang diunggah pengguna (bukan dokumen sumber). */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')
            ->whereNotIn('kind', ['pdf_source', 'excel_source', 'source']);
    }

    /** Lampiran terbaru (berdasarkan created_at) untuk ditampilkan di daftar. */
    public function latestAttachment(): MorphOne
    {
        return $this->morphOne(Attachment::class, 'attachable')
            ->whereNotIn('kind', ['pdf_source', 'excel_source', 'source'])
            ->ofMany('created_at', 'max');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RequestItem::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function remarkColumns(): HasMany
    {
        return $this->hasMany(RequestRemarkColumn::class)->orderBy('position');
    }

    public function extractionRuns(): HasMany
    {
        return $this->hasMany(ExtractionRun::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(StatusHistory::class, 'model_id')
            ->where('model_type', self::class)
            ->orderByDesc('created_at');
    }

    /**
     * Hitung total request (IDR) berdasarkan opsi harga terpilih per item.
     * Gunakan harga setelah markup, diskon, dan pajak.
     */
    public function calculateTotal(): float
    {
        if (! $this->relationLoaded('items')) {
            $this->load(['items.priceOptions.taxRate']);
        }

        $total = 0.0;
        $markupStatuses = ['approved', 'sent', 'complete'];
        $markupPct = in_array($this->extraction_status, $markupStatuses) ? (float) ($this->markup_pct ?? 10) : 0;

        foreach ($this->items as $item) {
            $selected = $item->priceOptions->firstWhere('is_selected', true)
                ?? $item->priceOptions->first();
            if (! $selected) {
                continue;
            }

            $qty = (float) $item->quantity;
            $cost = (float) $selected->cost_price;
            $discount = (float) ($selected->discount_pct ?? 0);

            $markedUp = $cost * (1 + $markupPct / 100);
            $afterDiscount = $markedUp * (1 - $discount / 100);

            $rate = (float) ($selected->taxRate?->rate ?? 0);

            if ($selected->price_includes_tax && $rate > 0) {
                $finalPrice = $afterDiscount;
            } else {
                $finalPrice = $afterDiscount * (1 + $rate);
            }

            $total += $qty * $finalPrice;
        }

        return round($total, 2);
    }
}
