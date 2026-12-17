<?php

namespace App\Http\Controllers;

use App\Support\InertiaPageVault;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InertiaPageBootController extends Controller
{
    public function __invoke(Request $request, string $token, InertiaPageVault $vault): Response
    {
        $page = $vault->pull($token);

        if (! is_array($page)) {
            // Token tidak valid/kadaluarsa — kembalikan 410 supaya klien bisa reload sekali
            abort(410, 'Data halaman kedaluwarsa. Silakan muat ulang halaman.');
        }

        return response()->json($page)
            ->header('Cache-Control', 'no-store, must-revalidate')
            ->header('Vary', 'Accept');
    }
}
