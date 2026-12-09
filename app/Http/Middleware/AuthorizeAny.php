<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Lolos bila pengguna memiliki salah satu permission: can_any:a,b */
class AuthorizeAny
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        abort_unless($user && collect($permissions)->contains(fn ($p) => $user->hasPermission($p)), 403);

        return $next($request);
    }
}
