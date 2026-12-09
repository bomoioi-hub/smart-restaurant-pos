<?php

namespace App\Providers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductModifier;
use App\Models\ProductVariant;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReturn;
use App\Models\StockOpname;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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

        // Di hosting yang memutus HTTPS di proxy depan (misalnya hosting gratis), PHP
        // dapat melihat permintaan sebagai http sehingga tautan CSS/JS menjadi http dan
        // diblokir browser. Bila APP_URL memakai https di production, paksa skema https.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
        Paginator::useBootstrapFive();

        // Alias polimorfik yang stabil (tidak bergantung nama kelas) untuk resep dan ledger.
        Relation::morphMap([
            'product' => Product::class,
            'product_variant' => ProductVariant::class,
            'product_modifier' => ProductModifier::class,
            'order' => Order::class,
            'order_item' => OrderItem::class,
            'purchase_receipt' => PurchaseReceipt::class,
            'purchase_return' => PurchaseReturn::class,
            'stock_opname' => StockOpname::class,
        ]);

        // Permission-based access control: setiap ability Gate diperiksa
        // terhadap permission peran pengguna. Mengembalikan null (bukan false)
        // agar Gate/Policy lain tetap dapat dievaluasi bila ada.
        Gate::before(fn (User $user, string $ability) => $user->hasPermission($ability) ? true : null);

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        Password::defaults(fn () => Password::min(8)->letters()->numbers());
    }
}
