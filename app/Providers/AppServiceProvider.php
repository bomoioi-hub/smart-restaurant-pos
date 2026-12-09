<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Carbon::setLocale(config('app.locale'));
        Paginator::useBootstrapFive();

        // Permission-based access control: setiap ability Gate diperiksa
        // terhadap permission peran pengguna. Mengembalikan null (bukan false)
        // agar Gate/Policy lain tetap dapat dievaluasi bila ada.
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ? true : null);

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        Password::defaults(fn () => Password::min(8)->letters()->numbers());
    }
}
