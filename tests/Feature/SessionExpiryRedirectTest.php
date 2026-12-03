<?php

namespace Tests\Feature;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SessionExpiryRedirectTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__test/expired-session', function () {
            throw new TokenMismatchException('CSRF token mismatch.');
        });
    }

    public function test_expired_session_redirects_browser_request_to_login_instead_of_error_page(): void
    {
        $response = $this->get('/__test/expired-session');

        $response->assertRedirect(route('login'));
        $response->assertSessionHas('status', 'Sesi Anda telah berakhir. Silakan login kembali.');
    }

    public function test_expired_session_redirects_inertia_request_to_login(): void
    {
        $response = $this
            ->withHeaders([
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $this->inertiaVersion(),
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept' => 'text/html, application/xhtml+xml',
            ])
            ->get('/__test/expired-session');

        // Inertia client wajib menerima 409 + X-Inertia-Location agar melakukan
        // full-page redirect ke login (tanpa modal error / halaman 419).
        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', route('login'));
    }

    public function test_expired_session_web_page_renders_login_without_error_page(): void
    {
        $response = $this->get('/__test/expired-session');

        $response->assertRedirect(route('login'));

        $followUp = $this->get(route('login'));
        $followUp->assertOk();
        $followUp->assertDontSee('419');
        $followUp->assertDontSee('Page Expired');
    }

    public function test_expired_session_returns_json_for_api_request(): void
    {
        $response = $this->getJson('/__test/expired-session');

        $response->assertStatus(419);
        $response->assertJson(['message' => 'Sesi Anda telah berakhir. Silakan login kembali.']);
    }

    private function inertiaVersion(): ?string
    {
        $manifest = public_path('build/manifest.json');
        return file_exists($manifest) ? hash_file('xxh128', $manifest) : null;
    }
}
