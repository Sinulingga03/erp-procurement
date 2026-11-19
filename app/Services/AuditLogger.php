<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Request as RequestModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    public function __construct(private readonly Request $http) {}

    /**
     * Catat perubahan yang tidak tercakup activity_log generik:
     * pergantian PIC, perubahan header/item, opsi harga terpilih, dan penghapusan.
     */
    public function record(
        string $action,
        ?RequestModel $request,
        ?Model $auditable,
        array $old = [],
        array $new = [],
        ?string $reason = null
    ): AuditLog {
        return AuditLog::create([
            'user_id'        => $this->http->user()?->id,
            'request_id'     => $request?->id,
            'action'         => $action,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id'   => $auditable?->getKey(),
            'old_values'     => $old ?: null,
            'new_values'     => $new ?: null,
            'reason'         => $reason,
            'ip_address'     => $this->http->ip(),
            'user_agent'     => substr((string) $this->http->userAgent(), 0, 2000),
        ]);
    }
}
