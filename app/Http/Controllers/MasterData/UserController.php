<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Concerns\ClampsPerPage;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Attachment;
use App\Models\User;
use App\Services\RequestStatusService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    use ClampsPerPage;

    public function index(Request $request): Response
    {
        $query = User::query()->with('roles:id,name');

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%"));
        }

        if ($request->filled('role')) {
            $role = $request->query('role');
            $query->whereHas('roles', fn ($q) => $q->where('name', $role));
        }

        if ($request->filled('status')) {
            $request->query('status') === 'verified'
                ? $query->whereNotNull('email_verified_at')
                : $query->whereNull('email_verified_at');
        }

        $perPage = $this->perPage($request, 15);

        $users = $query->orderBy('name')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'roles' => $user->roles->pluck('name')->values(),
                'approval_tier' => $user->approval_tier,
                'created_at' => $user->created_at?->toIso8601String(),
                'is_self' => $request->user()->id === $user->id,
            ]);

        return Inertia::render('MasterData/Users/Index', [
            'users' => $users,
            'roles' => Role::orderBy('name')->pluck('name')->values(),
            'filters' => $request->only(['search', 'role', 'status', 'per_page']),
            'counts' => [
                'total' => User::count(),
                'verified' => User::whereNotNull('email_verified_at')->count(),
            ],
            'approval_threshold' => RequestStatusService::approvalThreshold(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'roles' => 'required|array|min:1',
            'roles.*' => ['string', Rule::exists('roles', 'name')],
            'approval_tier' => 'nullable|string|in:all,below_limit,above_limit,none',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => bcrypt($validated['password']),
            'approval_tier' => $validated['approval_tier'] ?? null,
        ]);

        // Akun dibuat admin → dianggap tepercaya, tidak perlu verifikasi email.
        // (email_verified_at tidak ada di $fillable, jadi diset eksplisit.)
        $user->forceFill(['email_verified_at' => now()])->save();

        $user->syncRoles($validated['roles']);

        return back()->with('success', "User {$user->email} berhasil dibuat.");
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => 'nullable|string|min:8|confirmed',
            'roles' => 'required|array|min:1',
            'roles.*' => ['string', Rule::exists('roles', 'name')],
            'approval_tier' => 'nullable|string|in:all,below_limit,above_limit,none',
        ]);

        // Jangan sampai admin mengunci dirinya sendiri keluar.
        if ($user->id === $request->user()->id && ! in_array('super-admin', $validated['roles'], true)) {
            throw ValidationException::withMessages([
                'roles' => 'Tidak bisa mencabut role super-admin dari akun sendiri.',
            ]);
        }

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->approval_tier = $validated['approval_tier'] ?? null;
        if (! empty($validated['password'])) {
            $user->password = bcrypt($validated['password']);
        }
        $user->save();

        $user->syncRoles($validated['roles']);

        return back()->with('success', "User {$user->email} diperbarui.");
    }

    public function destroy(Request $request, User $user)
    {
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages([
                'user' => 'Tidak bisa menghapus akun sendiri.',
            ]);
        }

        if ($user->hasRole('super-admin') && User::role('super-admin')->count() <= 1) {
            throw ValidationException::withMessages([
                'user' => 'Minimal harus ada satu akun super-admin.',
            ]);
        }

        $requestCount = \App\Models\Request::where('pic_id', $user->id)->count();
        if ($requestCount > 0) {
            throw ValidationException::withMessages([
                'user' => "User ini masih memegang {$requestCount} request. Pindahkan PIC-nya terlebih dahulu.",
            ]);
        }

        $uploadCount = Attachment::where('uploaded_by', $user->id)->count();
        if ($uploadCount > 0) {
            throw ValidationException::withMessages([
                'user' => "User ini tercatat mengunggah {$uploadCount} dokumen. Nonaktifkan saja daripada dihapus.",
            ]);
        }

        $email = $user->email;
        $user->syncRoles([]);
        $user->delete();

        return back()->with('success', "User {$email} dihapus.");
    }

    public function updateApprovalThreshold(Request $request)
    {
        $validated = $request->validate([
            'approval_threshold' => 'required|numeric|min:1|max:999999999999.99',
        ]);

        AppSetting::set(
            'approval_threshold',
            $validated['approval_threshold'],
            'decimal',
            'Batas total request untuk approval tier atas'
        );

        return back()->with('success', 'Batas approval diperbarui.');
    }

    public function verify(User $user)
    {
        $user->forceFill(['email_verified_at' => now()])->save();

        return back()->with('success', "Email {$user->email} ditandai terverifikasi.");
    }
}
