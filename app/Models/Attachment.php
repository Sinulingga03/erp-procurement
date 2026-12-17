<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Attachment extends Model
{
    use LogsActivity;

    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'file_name',
        'file_path',
        'file_type',
        'kind',
        'original_name',
        'mime',
        'size',
        'sha256',
        'is_private',
        'uploaded_by',
    ];

    protected $casts = [
        'size' => 'integer',
        'is_private' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function attachable()
    {
        return $this->morphTo();
    }

    /**
     * Disk privat untuk berkas sumber. Berkas lama masih berada di disk public;
     * helper ini mencari di disk privat lebih dulu lalu fallback ke public.
     */
    public function resolvedDisk(): ?string
    {
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($this->file_path)) {
                return $disk;
            }
        }

        return null;
    }

    public function absolutePath(): ?string
    {
        $disk = $this->resolvedDisk();

        return $disk ? Storage::disk($disk)->path($this->file_path) : null;
    }

    public function isPubliclyReachable(): bool
    {
        return $this->resolvedDisk() === 'public';
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
