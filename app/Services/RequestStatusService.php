<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Request;
use App\Models\StatusHistory;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Matriks transisi status per peran (PRD §4) — satu sumber kebenaran untuk
 * policy, controller, dan UI.
 *
 * Aturan:
 *  - extracting / needs_review / in_pricing / returned / submitted / approved / sent dapat dibatalkan;
 *    complete dan cancelled bersifat final.
 *  - PIC hanya boleh pada request miliknya dan tidak boleh approve/send/complete/return.
 *  - PIC tidak boleh menyetujui request miliknya sendiri, kecuali role manajemen-purchasing.
 */
class RequestStatusService
{
    public const APPROVER_ROLES = ['super-admin', 'admin-procurement', 'manajemen-purchasing'];

    public const MATRIX = [
        'price' => [
            'label' => 'Input harga',
            'from' => ['needs_review', 'returned'],
            'to' => 'in_pricing',
            'roles' => ['super-admin', 'admin-procurement', 'pic-purchasing', 'manajemen-purchasing'],
            'pic_owner_only' => true,
        ],
        'submit' => [
            'label' => 'Ajukan approval',
            'from' => ['in_pricing'],
            'to' => 'submitted',
            'roles' => ['super-admin', 'admin-procurement', 'pic-purchasing', 'manajemen-purchasing'],
            'pic_owner_only' => true,
        ],
        'approve' => [
            'label' => 'Setujui Harga',
            'from' => ['submitted'],
            'to' => 'approved',
            'roles' => self::APPROVER_ROLES,
            'no_self_approval' => true,
            'self_approval_exempt_roles' => ['manajemen-purchasing'],
            'check_approval_limit' => true,
        ],
        'return' => [
            'label' => 'Tolak Harga',
            'from' => ['submitted'],
            'to' => 'returned',
            'roles' => self::APPROVER_ROLES,
            'require_reason' => true,
        ],
        'unapprove' => [
            'label' => 'Tolak Setuju (Kembali ke Input Harga)',
            'from' => ['approved'],
            'to' => 'in_pricing',
            'roles' => self::APPROVER_ROLES,
            'require_reason' => true,
        ],
        'send' => [
            'label' => 'Kirim',
            'from' => ['approved'],
            'to' => 'sent',
            'roles' => ['super-admin', 'admin-procurement'],
        ],
        'complete' => [
            'label' => 'Selesaikan',
            'from' => ['sent'],
            'to' => 'complete',
            'roles' => ['super-admin', 'admin-procurement'],
        ],
        'cancel' => [
            'label' => 'Batalkan',
            'from' => ['extracting', 'needs_review', 'in_pricing', 'returned', 'submitted', 'approved', 'sent'],
            'to' => 'cancelled',
            'roles' => ['super-admin', 'admin-procurement', 'pic-purchasing', 'manajemen-purchasing'],
            'pic_owner_only' => true,
            'require_reason' => true,
        ],
        'uncancel' => [
            'label' => 'Kembalikan dari Dibatalkan',
            'from' => ['cancelled'],
            'to' => 'returned',
            'roles' => ['super-admin', 'admin-procurement', 'manajemen-purchasing', 'it-admin'],
            'require_reason' => true,
        ],
    ];

    public const TERMINAL_STATUSES = ['complete'];

    /** Matriks status-ke-status, diturunkan dari MATRIX. */
    public const ALLOWED_TRANSITIONS = [
        'extracting' => ['needs_review', 'cancelled'],
        'needs_review' => ['in_pricing', 'cancelled'],
        'in_pricing' => ['submitted', 'cancelled'],
        'submitted' => ['approved', 'returned', 'cancelled'],
        'returned' => ['in_pricing', 'cancelled'],
        'approved' => ['sent', 'in_pricing', 'cancelled'],
        'sent' => ['complete', 'cancelled'],
        'cancelled' => ['returned'],
        'complete' => [],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::ALLOWED_TRANSITIONS[$from] ?? [], true);
    }

    public static function isTerminal(?string $status): bool
    {
        return in_array($status, self::TERMINAL_STATUSES, true);
    }

    /** Apakah peran + kepemilikan mengizinkan aksi (tanpa memeriksa status asal). */
    public static function roleAllows(Request $request, User $user, string $action): bool
    {
        $rule = self::MATRIX[$action] ?? null;
        if (! $rule || ! $user->hasAnyRole($rule['roles'])) {
            return false;
        }

        // Owner-only berlaku untuk semua role non-admin (termasuk manajemen purchasing).
        if (! empty($rule['pic_owner_only'])
            && ! $user->hasAnyRole(['super-admin', 'admin-procurement'])
            && (int) $request->pic_id !== (int) $user->id) {
            return false;
        }

        if (! empty($rule['no_self_approval'])
                    && (int) $request->pic_id === (int) $user->id
                    && ! $user->hasAnyRole($rule['self_approval_exempt_roles'] ?? [])) {
            return false;
        }

        if (! empty($rule['check_approval_limit']) && ! self::approvalTierAllows($request, $user)) {
            return false;
        }

        return true;
    }

    public static function approvalThreshold(): float
    {
        return (float) AppSetting::get('approval_threshold', 50000000);
    }

    public static function approvalTierAllows(Request $request, User $user): bool
    {
        $tier = $user->approval_tier;
        if ($tier === null || $tier === '' || $tier === 'all') {
            return true;
        }

        if ($tier === 'none') {
            return false;
        }

        $total = $request->calculateTotal();
        $threshold = self::approvalThreshold();

        return match ($tier) {
            'below_limit' => $total < $threshold,
            'above_limit' => $total >= $threshold,
            default => true,
        };
    }

    /** Apakah aksi valid pada status saat ini untuk pengguna ini. */
    public static function canPerform(Request $request, User $user, string $action): bool
    {
        $rule = self::MATRIX[$action] ?? null;
        if (! $rule) {
            return false;
        }

        $current = $request->extraction_status ?? 'in_pricing';
        if (self::isTerminal($current) || ! in_array($current, $rule['from'], true)) {
            return false;
        }

        return self::roleAllows($request, $user, $action);
    }

    /** @return array<int, string> aksi yang tersedia untuk pengguna pada status sekarang */
    public static function allowedActions(Request $request, ?User $user = null): array
    {
        if (! $user) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::MATRIX),
            fn (string $action) => self::canPerform($request, $user, $action)
        ));
    }

    public function transition(Request $request, string $newStatus, User $user, ?string $reason = null, ?string $action = null): Request
    {
        $currentStatus = $request->extraction_status ?? 'in_pricing';

        if ($action) {
            $rule = self::MATRIX[$action] ?? null;
        } else {
            $action = ($currentStatus === 'approved' && $newStatus === 'returned')
                ? 'unapprove'
                : $this->actionForStatus($newStatus);
            $rule = $action ? self::MATRIX[$action] : null;
        }

        if (! $rule || $rule['to'] !== $newStatus) {
            throw ValidationException::withMessages([
                'status' => "Status '{$newStatus}' tidak dapat dituju melalui alur ini.",
            ]);
        }

        if (! self::roleAllows($request, $user, $action)) {
            throw ValidationException::withMessages([
                'status' => 'Peran Anda tidak diizinkan melakukan aksi ini pada request tersebut.',
            ]);
        }

        $currentStatus = $request->extraction_status ?? 'in_pricing';

        if (self::isTerminal($currentStatus)) {
            throw ValidationException::withMessages([
                'status' => "Status '{$currentStatus}' bersifat final dan tidak dapat diubah.",
            ]);
        }

        if (! self::canTransition($currentStatus, $newStatus)) {
            throw ValidationException::withMessages([
                'status' => "Transisi status dari '{$currentStatus}' ke '{$newStatus}' tidak diizinkan.",
            ]);
        }

        if ($newStatus === 'submitted' && $request->items()->count() === 0) {
            throw ValidationException::withMessages([
                'items' => 'Request tidak dapat diajukan tanpa item.',
            ]);
        }

        if (! empty($rule['require_reason']) && trim((string) $reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan wajib diisi untuk aksi '.$rule['label'].'.',
            ]);
        }

        $oldStatus = $currentStatus;

        // Cancel juga menyimpan alasan & aktor ke Request untuk audit & soft delete
        if ($newStatus === 'cancelled') {
            $request->deleted_reason = $reason;
            $request->deleted_by = $user->id;
        }

        $request->extraction_status = $newStatus;
        $request->status = match ($newStatus) {
            'extracting', 'needs_review', 'in_pricing', 'returned' => 'draft',
            'submitted' => 'submitted',
            'approved' => 'approved',
            'sent' => 'sent',
            'complete' => 'complete',
            'cancelled' => 'cancelled',
            default => 'draft',
        };
        // Status merupakan perubahan pada request yang sama; naikkan version agar
        // klien berikutnya mengirim token optimistik yang sesuai dengan DB.
        $request->version = (int) $request->version + 1;
        $request->save();

        StatusHistory::create([
            'model_type' => Request::class,
            'model_id' => $request->id,
            'from_status' => $oldStatus,
            'to_status' => $newStatus,
            'changed_by' => $user->id,
            'reason' => $reason,
        ]);

        $this->audit->record(
            'status.transition',
            $request,
            $request,
            ['extraction_status' => $oldStatus, 'status' => $request->getOriginal('status')],
            ['extraction_status' => $newStatus, 'action' => $action],
            $reason
        );

        return $request->refresh();
    }

    /** @return array<int, array{action:string,label:string,to:string}> */
    public static function availableForUi(Request $request, ?User $user): array
    {
        return array_map(
            fn (string $action) => [
                'action' => $action,
                'label' => self::MATRIX[$action]['label'],
                'to' => self::MATRIX[$action]['to'],
            ],
            self::allowedActions($request, $user)
        );
    }

    private function actionForStatus(string $status): ?string
    {
        foreach (self::MATRIX as $action => $rule) {
            if ($rule['to'] === $status) {
                return $action;
            }
        }

        return null;
    }
}
