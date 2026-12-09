<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Inventory\IngredientCategoryController;
use App\Http\Controllers\Inventory\IngredientController;
use App\Http\Controllers\Inventory\UnitController;
use App\Http\Controllers\Menu\CategoryController;
use App\Http\Controllers\Menu\ProductController;
use App\Http\Controllers\Menu\ProductOptionController;
use App\Http\Controllers\Menu\RecipeController;
use App\Http\Controllers\Purchasing\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    // Lapisan kedua pembatasan per IP, di samping limiter per username+IP di LoginRequest.
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::middleware(['auth', 'active', 'password.changed'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/password', [PasswordController::class, 'edit'])->name('password.change');
    Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('password.change.update');

    Route::get('/', HomeController::class)->name('home');

    // ---------- Menu (Phase 2) ----------
    Route::prefix('menu')->name('menu.')->group(function () {
        Route::middleware('can:menu.manage')->group(function () {
            Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
            Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

            Route::post('products/{product}/variants', [ProductOptionController::class, 'storeVariant'])->name('products.variants.store');
            Route::put('products/{product}/variants/{variant}', [ProductOptionController::class, 'updateVariant'])->name('products.variants.update');
            Route::delete('products/{product}/variants/{variant}', [ProductOptionController::class, 'destroyVariant'])->name('products.variants.destroy');
            Route::post('products/{product}/modifiers', [ProductOptionController::class, 'storeModifier'])->name('products.modifiers.store');
            Route::put('products/{product}/modifiers/{modifier}', [ProductOptionController::class, 'updateModifier'])->name('products.modifiers.update');
            Route::delete('products/{product}/modifiers/{modifier}', [ProductOptionController::class, 'destroyModifier'])->name('products.modifiers.destroy');
            Route::post('products/{product}/schedules', [ProductOptionController::class, 'storeSchedule'])->name('products.schedules.store');
            Route::delete('products/{product}/schedules/{schedule}', [ProductOptionController::class, 'destroySchedule'])->name('products.schedules.destroy');

            Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        });

        Route::middleware('can:menu.view')->group(function () {
            Route::get('products', [ProductController::class, 'index'])->name('products.index');
            Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        });

        Route::middleware('can:recipes.manage')->where(['type' => 'product|variant|modifier', 'id' => '[0-9]+'])->group(function () {
            Route::get('recipes/{type}/{id}', [RecipeController::class, 'edit'])->name('recipes.edit');
            Route::put('recipes/{type}/{id}', [RecipeController::class, 'update'])->name('recipes.update');
            Route::delete('recipes/{type}/{id}', [RecipeController::class, 'destroy'])->name('recipes.destroy');
            Route::get('recipes/{type}/{id}/versions/{recipe}', [RecipeController::class, 'show'])->name('recipes.show');
        });
    });

    // ---------- Inventori (Phase 2) ----------
    Route::prefix('inventory')->name('inventory.')->group(function () {
        Route::middleware('can:ingredients.manage')->group(function () {
            Route::get('ingredients/create', [IngredientController::class, 'create'])->name('ingredients.create');
            Route::post('ingredients', [IngredientController::class, 'store'])->name('ingredients.store');
            Route::get('ingredients/{ingredient}/edit', [IngredientController::class, 'edit'])->name('ingredients.edit');
            Route::put('ingredients/{ingredient}', [IngredientController::class, 'update'])->name('ingredients.update');
            Route::delete('ingredients/{ingredient}', [IngredientController::class, 'destroy'])->name('ingredients.destroy');
            Route::post('ingredients/{ingredient}/conversions', [IngredientController::class, 'storeConversion'])->name('ingredients.conversions.store');
            Route::delete('ingredients/{ingredient}/conversions/{conversion}', [IngredientController::class, 'destroyConversion'])->name('ingredients.conversions.destroy');

            Route::post('categories', [IngredientCategoryController::class, 'store'])->name('categories.store');
            Route::put('categories/{category}', [IngredientCategoryController::class, 'update'])->name('categories.update');
            Route::delete('categories/{category}', [IngredientCategoryController::class, 'destroy'])->name('categories.destroy');
            Route::post('units', [UnitController::class, 'store'])->name('units.store');
        });

        Route::middleware('can:ingredients.view')->group(function () {
            Route::get('ingredients', [IngredientController::class, 'index'])->name('ingredients.index');
            Route::get('ingredients/{ingredient}', [IngredientController::class, 'show'])->name('ingredients.show');
            Route::get('categories', [IngredientCategoryController::class, 'index'])->name('categories.index');
            Route::get('units', [UnitController::class, 'index'])->name('units.index');
        });
    });

    // ---------- Pembelian (Phase 2: supplier) ----------
    Route::prefix('purchasing')->name('purchasing.')->middleware('can:suppliers.manage')->group(function () {
        Route::resource('suppliers', SupplierController::class)->except('show');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('can:users.manage')->group(function () {
            Route::resource('users', UserController::class)->except('show');
        });

        Route::middleware('can:roles.manage')->group(function () {
            Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
            Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
            Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        });

        Route::middleware('can:settings.manage')->group(function () {
            Route::get('settings', [SettingController::class, 'edit'])->name('settings.edit');
            Route::put('settings', [SettingController::class, 'update'])->name('settings.update');
        });

        Route::middleware('can:audit.view')->group(function () {
            Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
            Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit.show');
        });
    });
});
