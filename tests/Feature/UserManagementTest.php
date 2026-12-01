<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    private function admin(): User
    {
        return User::where('email', 'doski@sillo.group')->firstOrFail();
    }

    private function userWithRole(string $role, string $email): User
    {
        $user = User::create([
            'name' => 'Uji ' . $role,
            'email' => $email,
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    #[Test]
    public function super_admin_can_open_user_page(): void
    {
        $this->actingAs($this->admin())
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('MasterData/Users/Index')
                ->has('users.data')
                ->has('roles'));
    }

    #[Test]
    public function it_admin_can_open_user_page_and_other_roles_cannot(): void
    {
        $itAdmin = $this->userWithRole('it-admin', 'allowed.it-admin@sillo.test');
        $this->actingAs($itAdmin)
            ->get('/users')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('MasterData/Users/Index')
                ->has('users.data')
                ->has('roles'));
        $this->actingAs($itAdmin)->post('/users', [])->assertSessionHasErrors(['name', 'email', 'password', 'roles']);

        foreach (['admin-procurement', 'pic-purchasing', 'finance-admin', 'logistik'] as $role) {
            $user = $this->userWithRole($role, "blocked.{$role}@sillo.test");
            $this->actingAs($user)->get('/users')->assertForbidden();
            $this->actingAs($user)->post('/users', [])->assertForbidden();
        }
    }

    #[Test]
    public function super_admin_can_create_user_with_roles(): void
    {
        $this->actingAs($this->admin())
            ->post('/users', [
                'name' => 'Petugas Baru',
                'email' => 'petugas.baru@sillo.test',
                'password' => 'RahasiaKuat1!',
                'password_confirmation' => 'RahasiaKuat1!',
                'roles' => ['pic-purchasing', 'logistik'],
            ])
            ->assertRedirect();

        $user = User::where('email', 'petugas.baru@sillo.test')->firstOrFail();
        $this->assertTrue(Hash::check('RahasiaKuat1!', $user->password));
        $this->assertNotNull($user->email_verified_at);
        $this->assertEqualsCanonicalizing(['pic-purchasing', 'logistik'], $user->getRoleNames()->all());
    }

    #[Test]
    public function create_rejects_unknown_role(): void
    {
        $this->actingAs($this->admin())
            ->post('/users', [
                'name' => 'Salah Role',
                'email' => 'salah.role@sillo.test',
                'password' => 'RahasiaKuat1!',
                'password_confirmation' => 'RahasiaKuat1!',
                'roles' => ['dewa-matahari'],
            ])
            ->assertSessionHasErrors('roles.0');

        $this->assertNull(User::where('email', 'salah.role@sillo.test')->first());
    }

    #[Test]
    public function admin_cannot_demote_self(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->patch("/users/{$admin->id}", [
                'name' => $admin->name,
                'email' => $admin->email,
                'roles' => ['pic-purchasing'],
            ])
            ->assertSessionHasErrors('roles');

        $this->assertTrue($admin->fresh()->hasRole('super-admin'));
    }

    #[Test]
    public function admin_cannot_delete_self(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->delete("/users/{$admin->id}")
            ->assertSessionHasErrors('user');

        $this->assertNotNull(User::find($admin->id));
    }

    #[Test]
    public function super_admin_can_delete_other_user_and_roles_are_detached(): void
    {
        $target = $this->userWithRole('logistik', 'hapus.saya@sillo.test');

        $this->actingAs($this->admin())
            ->delete("/users/{$target->id}")
            ->assertRedirect();

        $this->assertNull(User::find($target->id));
        $this->assertSame(0, DB::table('model_has_roles')->where('model_id', $target->id)->count());
    }

    #[Test]
    public function verify_action_marks_email_verified(): void
    {
        $target = User::create([
            'name' => 'Belum Verifikasi',
            'email' => 'belum.verifikasi@sillo.test',
            'password' => bcrypt('password'),
        ]);

        $this->actingAs($this->admin())
            ->patch("/users/{$target->id}/verify")
            ->assertRedirect();

        $this->assertNotNull($target->fresh()->email_verified_at);
    }

    /** Tidak ada jalur pendaftaran mandiri: endpoint register mati total. */
    #[Test]
    public function self_registration_is_not_available(): void
    {
        $this->get('/register')->assertNotFound();

        $this->post('/register', [
            'name' => 'Pendaftar Sendiri',
            'email' => 'daftar.sendiri@sillo.test',
            'password' => 'RahasiaKuat1!',
            'password_confirmation' => 'RahasiaKuat1!',
        ])->assertNotFound();

        $this->assertNull(User::where('email', 'daftar.sendiri@sillo.test')->first());
    }

    /** Profil sendiri tidak bisa dipakai menaikkan role. */
    #[Test]
    public function profile_update_cannot_escalate_roles(): void
    {
        $pic = $this->userWithRole('pic-purchasing', 'profil.pic@sillo.test');

        $this->actingAs($pic)
            ->patch('/profile', [
                'name' => 'Profil PIC',
                'email' => 'profil.pic@sillo.test',
                'roles' => ['super-admin'],
            ])
            ->assertRedirect();

        $this->assertEquals(['pic-purchasing'], $pic->fresh()->getRoleNames()->all());
    }

    /** Super-admin terakhir tidak boleh menghapus akunnya sendiri lewat Profil. */
    #[Test]
    public function last_super_admin_cannot_delete_own_account(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors('password');

        $this->assertNotNull(User::find($admin->id));
    }
}
