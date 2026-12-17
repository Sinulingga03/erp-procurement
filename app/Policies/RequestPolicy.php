<?php

namespace App\Policies;

use App\Models\Request;
use App\Models\User;
use App\Services\RequestStatusService;
use App\Support\StaffRoles;

class RequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(StaffRoles::ALL);
    }

    /**
     * Semua role internal boleh MELIHAT semua request.
     * Hak mengubah tetap milik PIC pemilik request (atau admin) — lihat update().
     */
    public function view(User $user, Request $request): bool
    {
        if ($this->viewAny($user)) {
            return true;
        }

        return $request->pic_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin-procurement', 'pic-purchasing', 'manajemen-purchasing', 'it-admin']);
    }

    public function update(User $user, Request $request): bool
    {
        // admin-procurement: read-only, tidak boleh edit request.
        if ($user->hasRole('admin-procurement')) {
            return false;
        }

        // Super-admin dan it-admin: full access.
        if ($user->hasAnyRole(['super-admin', 'it-admin'])) {
            return true;
        }

        // Manajemen purchasing hanya boleh mengubah request yang menjadi PIC-nya.
        if ($user->hasRole('manajemen-purchasing')) {
            return $request->pic_id === $user->id;
        }

        // PIC purchasing (dan role lain): boleh edit jika user adalah PIC request
        // ATAU PIC pada salah satu item (delegasi baris).
        if ($request->pic_id === $user->id) {
            return true;
        }

        // Cek delegasi PIC pada item
        return $request->items()->where('pic_id', $user->id)->exists();
    }

    /**
     * Request yang sudah DIBATALKAN boleh dihapus oleh siapa pun yang berhak
     * membatalkannya (super-admin, admin-procurement, PIC pemilik, manajemen).
     * Untuk status lain, penghapusan (yang sekaligus membatalkan) tetap
     * hanya milik super-admin.
     */
    public function delete(User $user, Request $request): bool
    {
        if ($user->hasRole('super-admin', 'it-admin')) {
            return true;
        }

        if ($request->extraction_status === 'cancelled') {
            return RequestStatusService::roleAllows($request, $user, 'cancel');
        }

        return false;
    }

    public function changeOwner(User $user, Request $request): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin-procurement', 'manajemen-purchasing', 'it-admin']);
    }

    public function transition(User $user, Request $request, string $action): bool
    {
        // admin-procurement: boleh price (confirm ekstraksi), return (tolak harga), unapprove (tolak setuju), uncancel (kembalikan dari dibatalkan).
        if ($user->hasRole('admin-procurement')) {
            return in_array($action, ['price', 'return', 'unapprove', 'uncancel'], true);
        }

        // it-admin, super-admin, manajemen-purchasing: boleh uncancel
        if ($user->hasAnyRole(['it-admin', 'super-admin', 'manajemen-purchasing'])) {
            if ($action === 'uncancel') {
                return true;
            }
        }

        return RequestStatusService::canPerform($request, $user, $action);
    }
}
