<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Ai\AiController;
use App\Http\Controllers\Ai\CalendarController;
use App\Http\Controllers\Ai\InsightController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Finance\ExpenseCategoryController;
use App\Http\Controllers\Finance\ExpenseController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Inventory\IngredientCategoryController;
use App\Http\Controllers\Inventory\IngredientController;
use App\Http\Controllers\Inventory\StockAdjustmentController;
use App\Http\Controllers\Inventory\StockMovementController;
use App\Http\Controllers\Inventory\StockOpnameController;
use App\Http\Controllers\Inventory\UnitController;
use App\Http\Controllers\Kitchen\KitchenController;
use App\Http\Controllers\Menu\CategoryController;
use App\Http\Controllers\Menu\ProductController;
use App\Http\Controllers\Menu\ProductOptionController;
use App\Http\Controllers\Menu\RecipeController;
use App\Http\Controllers\Pos\PosController;
use App\Http\Controllers\Purchasing\PurchaseController;
use App\Http\Controllers\Purchasing\PurchaseReceiptController;
use App\Http\Controllers\Purchasing\PurchaseReturnController;
use App\Http\Controllers\Purchasing\SupplierController;
use App\Http\Controllers\Purchasing\SupplierPaymentController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Sales\OrderController;
use App\Http\Controllers\Sales\ShiftController;
use App\Http\Controllers\Sales\TableBoardController;
use App\Http\Controllers\Sales\TableController;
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
    Route::put('/password/pin', [PasswordController::class, 'updatePin'])->middleware('throttle:10,1')->name('password.pin.update');

    Route::get('/', HomeController::class)->name('home');

    // ---------- Phase 6: dashboard, pengeluaran, pelanggan, laporan ----------
    Route::get('dashboard', DashboardController::class)->middleware('can:dashboard.view')->name('dashboard');

    Route::prefix('finance')->name('finance.')->middleware('can:expenses.manage')->group(function () {
        Route::get('expenses', [ExpenseController::class, 'index'])->name('expenses.index');
        Route::get('expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
        Route::post('expenses', [ExpenseController::class, 'store'])->name('expenses.store');
        Route::get('expenses/{expense}/edit', [ExpenseController::class, 'edit'])->name('expenses.edit');
        Route::put('expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
        Route::post('expenses/{expense}/cancel', [ExpenseController::class, 'cancel'])->name('expenses.cancel');
        Route::get('expense-categories', [ExpenseCategoryController::class, 'index'])->name('categories.index');
        Route::post('expense-categories', [ExpenseCategoryController::class, 'store'])->name('categories.store');
        Route::put('expense-categories/{category}', [ExpenseCategoryController::class, 'update'])->name('categories.update');
    });

    Route::prefix('customers')->name('customers.')->group(function () {
        Route::middleware('can:customers.manage')->group(function () {
            Route::get('create', [CustomerController::class, 'create'])->name('create');
            Route::post('/', [CustomerController::class, 'store'])->name('store');
            Route::get('{customer}/edit', [CustomerController::class, 'edit'])->name('edit');
            Route::put('{customer}', [CustomerController::class, 'update'])->name('update');
            Route::delete('{customer}', [CustomerController::class, 'destroy'])->name('destroy');
        });
        Route::middleware('can:customers.view')->group(function () {
            Route::get('/', [CustomerController::class, 'index'])->name('index');
            Route::get('{customer}', [CustomerController::class, 'show'])->name('show')->whereNumber('customer');
        });
    });

    // ---------- Phase 7: AI lokal ----------
    Route::prefix('ai')->name('ai.')->group(function () {
        Route::middleware('can:ai.view')->group(function () {
            Route::get('/', [AiController::class, 'index'])->name('index');
            Route::get('models/{model}', [AiController::class, 'show'])->name('show');
            Route::get('insights', [InsightController::class, 'index'])->name('insights.index');
            Route::get('insights/{insight}', [InsightController::class, 'show'])->name('insights.show')->whereNumber('insight');
        });
        Route::middleware('can:ai.manage')->group(function () {
            Route::post('train', [AiController::class, 'train'])->middleware('throttle:6,1')->name('train');
            Route::post('insights', [InsightController::class, 'generate'])->middleware('throttle:10,1')->name('insights.generate');
            Route::put('insights/settings', [InsightController::class, 'settings'])->name('insights.settings');
            Route::get('calendar', [CalendarController::class, 'index'])->name('calendar');
            Route::post('holidays', [CalendarController::class, 'storeHoliday'])->name('holidays.store');
            Route::delete('holidays/{holiday}', [CalendarController::class, 'destroyHoliday'])->name('holidays.destroy');
            Route::post('promotions', [CalendarController::class, 'storePromotion'])->name('promotions.store');
            Route::delete('promotions/{promotion}', [CalendarController::class, 'destroyPromotion'])->name('promotions.destroy');
        });
    });

    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('sales', [ReportController::class, 'sales'])->middleware('can:reports.view')->name('sales');
        Route::get('profit-loss', [ReportController::class, 'profitLoss'])->middleware('can:reports.financial')->name('profit-loss');
    });

    // ---------- Kasir (Phase 3) ----------
    Route::prefix('pos')->name('pos.')->middleware('can:pos.access')->group(function () {
        Route::get('/', [PosController::class, 'index'])->name('index');
        Route::post('orders', [PosController::class, 'store'])->name('orders.store');
        Route::get('orders/open', [PosController::class, 'open'])->name('orders.open');
        Route::get('orders/{order}', [PosController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/items', [PosController::class, 'addItems'])->name('orders.items');
        Route::post('orders/{order}/payments', [PosController::class, 'pay'])->name('orders.pay');
        Route::post('orders/{order}/split', [PosController::class, 'split'])->name('orders.split');
        Route::post('orders/{order}/void', [PosController::class, 'void'])->name('orders.void');
        Route::post('authorizations', [PosController::class, 'authorizeAction'])->middleware('throttle:20,1')->name('authorizations.store');
        Route::get('customers', [PosController::class, 'customers'])->name('customers.index');
        Route::post('customers', [PosController::class, 'storeCustomer'])->name('customers.store');
    });

    Route::middleware('can:shifts.manage')->group(function () {
        Route::get('shifts/create', [ShiftController::class, 'create'])->name('shifts.create');
        Route::post('shifts', [ShiftController::class, 'store'])->name('shifts.store');
        Route::post('shifts/{shift}/transactions', [ShiftController::class, 'transaction'])->name('shifts.transactions.store');
    });
    Route::middleware('can_any:shifts.manage,shifts.view_all')->group(function () {
        Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index');
        Route::get('shifts/{shift}', [ShiftController::class, 'show'])->name('shifts.show');
        Route::put('shifts/{shift}/close', [ShiftController::class, 'close'])->name('shifts.close');
    });

    Route::middleware('can:orders.view')->group(function () {
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::get('orders/{order}/receipt', [OrderController::class, 'receipt'])->name('orders.receipt');
        Route::get('orders/{order}/receipt.pdf', [OrderController::class, 'receiptPdf'])->name('orders.receipt.pdf');
        Route::get('orders/{order}/invoice.pdf', [OrderController::class, 'invoicePdf'])->name('orders.invoice.pdf');
        Route::post('orders/{order}/void', [OrderController::class, 'void'])->name('orders.void');
        Route::post('orders/{order}/refund', [OrderController::class, 'refund'])->name('orders.refund');
    });

    // ---------- Dapur & meja (Phase 4) ----------
    Route::prefix('kitchen')->name('kitchen.')->middleware('can:kitchen.access')->group(function () {
        Route::get('/', [KitchenController::class, 'index'])->name('index');
        Route::get('board', [KitchenController::class, 'board'])->name('board');
        Route::post('tickets/{ticket}/advance', [KitchenController::class, 'advance'])->name('tickets.advance');
        Route::get('tickets/{ticket}/print', [KitchenController::class, 'print'])->name('tickets.print');
    });

    Route::middleware('can:tables.manage')->group(function () {
        Route::get('tables/board', [TableBoardController::class, 'board'])->name('tables.board');
        Route::put('tables/{table}/status', [TableBoardController::class, 'status'])->name('tables.status');
        Route::get('tables/{table}/history', [TableBoardController::class, 'history'])->name('tables.history');
        Route::post('orders/{order}/move-table', [TableBoardController::class, 'move'])->name('orders.move-table');
        Route::post('orders/{order}/merge', [TableBoardController::class, 'merge'])->name('orders.merge');
        Route::get('tables', [TableController::class, 'index'])->name('tables.index');
        Route::post('tables', [TableController::class, 'store'])->name('tables.store');
        Route::put('tables/{table}', [TableController::class, 'update'])->name('tables.update');
        Route::delete('tables/{table}', [TableController::class, 'destroy'])->name('tables.destroy');
    });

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
            Route::get('movements', [StockMovementController::class, 'index'])->name('movements.index');
            Route::get('expiring', [StockMovementController::class, 'expiring'])->name('expiring');
        });

        // ---------- Phase 5: penyesuaian stok & stock opname ----------
        Route::middleware('can:stock.adjust')->group(function () {
            Route::get('adjustments', [StockAdjustmentController::class, 'create'])->name('adjustments.create');
            Route::post('adjustments', [StockAdjustmentController::class, 'store'])->name('adjustments.store');
        });
        Route::middleware('can:stock.opname')->group(function () {
            Route::get('opnames', [StockOpnameController::class, 'index'])->name('opnames.index');
            Route::post('opnames', [StockOpnameController::class, 'store'])->name('opnames.store');
            Route::get('opnames/{opname}', [StockOpnameController::class, 'show'])->name('opnames.show');
            Route::put('opnames/{opname}', [StockOpnameController::class, 'update'])->name('opnames.update');
            Route::post('opnames/{opname}/cancel', [StockOpnameController::class, 'cancel'])->name('opnames.cancel');
            Route::get('opnames/{opname}/print', [StockOpnameController::class, 'print'])->name('opnames.print');
        });
    });

    // ---------- Pembelian (Phase 2: supplier) ----------
    Route::prefix('purchasing')->name('purchasing.')->group(function () {
        Route::middleware('can:suppliers.manage')->group(function () {
            Route::resource('suppliers', SupplierController::class)->except('show');
        });

        // ---------- Phase 5: purchase order, penerimaan, pembayaran, retur ----------
        Route::middleware('can_any:purchases.manage,purchases.receive')->group(function () {
            Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases.index');
            Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show')->whereNumber('purchase');
            Route::get('purchases/{purchase}/print', [PurchaseController::class, 'print'])->name('purchases.print');
            Route::get('purchases/{purchase}/receipts/create', [PurchaseReceiptController::class, 'create'])->name('receipts.create');
            Route::post('purchases/{purchase}/receipts', [PurchaseReceiptController::class, 'store'])->name('receipts.store');
        });
        Route::middleware('can:purchases.receive')->group(function () {
            Route::post('receipts/{receipt}/validate', [PurchaseReceiptController::class, 'validateReceipt'])->name('receipts.validate');
        });
        Route::middleware('can:purchases.manage')->group(function () {
            Route::get('purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
            Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
            Route::get('purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->name('purchases.edit');
            Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
            Route::post('purchases/{purchase}/order', [PurchaseController::class, 'order'])->name('purchases.order');
            Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');
            Route::put('purchases/{purchase}/invoice', [PurchaseController::class, 'invoice'])->name('purchases.invoice');
            Route::post('receipts/{receipt}/cancel', [PurchaseReceiptController::class, 'cancel'])->name('receipts.cancel');
            Route::post('purchases/{purchase}/payments', [SupplierPaymentController::class, 'store'])->name('payments.store');
            Route::get('payables', [SupplierPaymentController::class, 'payables'])->name('payables');
            Route::get('purchases/{purchase}/returns/create', [PurchaseReturnController::class, 'create'])->name('returns.create');
            Route::post('purchases/{purchase}/returns', [PurchaseReturnController::class, 'store'])->name('returns.store');
        });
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

        // ---------- Phase 9: backup & pemeriksaan keamanan ----------
        Route::middleware('can:backup.manage')->group(function () {
            Route::get('backups', [BackupController::class, 'index'])->name('backups.index');
            Route::post('backups', [BackupController::class, 'store'])->middleware('throttle:5,1')->name('backups.store');
            Route::post('backups/{backup}/verify', [BackupController::class, 'verify'])->name('backups.verify');
            Route::get('backups/{backup}/download', [BackupController::class, 'download'])->middleware('throttle:10,1')->name('backups.download');
        });

        Route::middleware('can:audit.view')->group(function () {
            Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
            Route::get('audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit.show');
        });
    });
});
