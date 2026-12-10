<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PurchasingUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DefaultPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function seeded_purchasing_accounts_use_lowercase_sim_email_and_must_change_password(): void
    {
        $this->seed(PurchasingUserSeeder::class);

        $chantika = User::where('email', 'chantika@sim.com')->firstOrFail();

        $this->assertTrue($chantika->must_change_password);
        $this->assertTrue(Hash::check('password', $chantika->password));
        $this->assertTrue($chantika->hasRole('pic-purchasing'));

        $mario = User::where('email', 'mario@sim.com')->firstOrFail();
        $this->assertTrue($mario->hasRole('super-admin'));
        $this->assertTrue($mario->hasRole('manajemen-purchasing'));

        $simUsers = User::where('email', 'like', '%@sim.com')->get();
        $this->assertCount(18, $simUsers);
        foreach ($simUsers as $simUser) {
            $this->assertSame(strtolower($simUser->email), $simUser->email);
        }
    }

    #[Test]
    public function default_password_flag_is_shared_to_inertia_and_cleared_after_change(): void
    {
        Role::findOrCreate('pic-purchasing', 'web');
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'must_change_password' => true,
        ]);
        $user->assignRole('pic-purchasing');

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.mustChangePassword', true));

        $this->actingAs($user)
            ->put('/password', [
                'current_password' => 'password',
                'password' => 'PasswordBaru2026!',
                'password_confirmation' => 'PasswordBaru2026!',
            ])
            ->assertSessionHasNoErrors();

        $user->refresh();

        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('PasswordBaru2026!', $user->password));

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('auth.mustChangePassword', false));
    }

    #[Test]
    public function wrong_current_password_keeps_flag_active(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'must_change_password' => true,
        ]);

        $this->actingAs($user)
            ->put('/password', [
                'current_password' => 'salah',
                'password' => 'PasswordBaru2026!',
                'password_confirmation' => 'PasswordBaru2026!',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue($user->fresh()->must_change_password);
    }
}
