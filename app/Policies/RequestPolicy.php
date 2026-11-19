<?php

namespace App\Policies;

use App\Models\Request;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(\App\Support\StaffRoles::ALL);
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
        return $user->hasAnyRole(['super-admin', 'admin-procurement', 'pic-purchasing', 'manajemen-purchasing']);
    }

    public function update(User $user, Request $request): bool
    {
        // Owner (PIC) or Admin can update
        if ($user->hasAnyRole(['super-admin', 'admin-procurement', 'manajemen-purchasing'])) {
            return true;
        }
        return $request->pic_id === $user->id;
    }

    public function delete(User $user, Request $request): bool
    {
        // Hanya super-admin yang boleh menghapus request beserta itemnya
        return $user->hasRole('super-admin');
    }

    public function changeOwner(User $user, Request $request): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin-procurement','manajemen-purchasing']);
    }

    public function transition(User $user, Request $request, string $action): bool
    {
        return \App\Services\RequestStatusService::canPerform($request, $user, $action);
    }
}