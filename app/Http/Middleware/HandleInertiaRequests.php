<?php

namespace App\Http\Middleware;

use App\Support\StaffRoles;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                'roles' => $request->user()?->getRoleNames() ?? [],
                'permissions' => $request->user()?->getAllPermissions()->pluck('name') ?? [],
                'mustChangePassword' => (bool) ($request->user()?->must_change_password ?? false),
            ],
            // Dipakai UI untuk menyembunyikan tombol yang pasti 403 di server.
            'can' => [
                'manage_master_data' => $request->user()?->hasAnyRole(['super-admin', 'it-admin', 'admin-procurement']) ?? false,
                'edit_master_data' => $request->user()?->hasAnyRole(['super-admin', 'it-admin', 'admin-procurement', 'manajemen-purchasing']) ?? false,
                'view_documents' => $request->user()?->hasAnyRole(StaffRoles::ALL) ?? false,
            ],
            'canRegister' => (bool) config('app.allow_registration'),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
