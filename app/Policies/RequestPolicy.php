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
        // Pemilik request (PIC) dapat mengubah miliknya; admin dapat mengubah semua.
        // Manajemen purchasing hanya boleh mengubah request yang menjadi PIC-nya.
        if ($user->hasAnyRole(['super-admin', 'admin-procurement', 'it-admin'])) {
            return true;
        }

        return $request->pic_id === $user->id;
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
        return RequestStatusService::canPerform($request, $user, $action);
    }
}
