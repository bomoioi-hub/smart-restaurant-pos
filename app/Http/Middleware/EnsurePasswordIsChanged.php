<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun dengan must_change_password (akun awal atau password direset admin)
 * hanya boleh membuka halaman ganti password dan logout.
 */
class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->must_change_password && ! $request->routeIs('password.change', 'password.change.update', 'logout')) {
            return redirect()->route('password.change')
                ->with('warning', 'Demi keamanan, ganti password Anda sebelum melanjutkan.');
        }

        return $next($request);
    }
}
