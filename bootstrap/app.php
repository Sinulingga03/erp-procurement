<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Remark item diketik langsung (auto-save): pertahankan spasi akhir hanya
        // pada endpoint ini agar respons server tidak menggeser kursor. TrimStrings
        // berjalan sebelum routing, jadi cocokkan lewat pola path (bukan nama route).
        TrimStrings::skipWhen(
            fn (Request $request): bool => $request->is('requests/*/items/*/remarks')
                || $request->is('api/requests/*/items/*/remarks')
        );

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /*
         * Sesi kedaluwarsa (CSRF token tidak cocok, HTTP 419): arahkan ke halaman
         * login, jangan tampilkan halaman error "Page Expired".
         */
        $expiredSession = function (Request $request) {
            $message = 'Sesi Anda telah berakhir. Silakan login kembali.';
            $loginUrl = route('login');

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 419);
            }

            if ($request->header('X-Inertia') === 'true') {
                $request->session()->flash('status', $message);

                return response('', 409)->header('X-Inertia-Location', $loginUrl);
            }

            return redirect()->guest($loginUrl)->with('status', $message);
        };

        $exceptions->render(function (TokenMismatchException $exception, Request $request) use ($expiredSession) {
            return $expiredSession($request);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($expiredSession) {
            if ($exception->getStatusCode() !== 419) {
                return null;
            }

            return $expiredSession($request);
        });
    })->create();
