<?php

use App\Exceptions\InsufficientStockException;
use App\Exceptions\PosException;
use App\Exceptions\UnitConversionException;
use App\Http\Middleware\AuthorizeAny;
use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'can_any' => AuthorizeAny::class,
        ]);
        $middleware->web(append: [SecurityHeaders::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Pelanggaran aturan bisnis ditampilkan sebagai pesan yang dapat dipahami kasir (422),
        // bukan halaman error 500.
        $exceptions->render(function (PosException|InsufficientStockException|UnitConversionException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'shortages' => $e instanceof InsufficientStockException ? $e->shortages : null,
                ], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        });
    })->create();
