<?php

use App\Http\Controllers\DemoController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CoustomerController;
use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\CustomerPriceController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\OverheadCostController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\DokanController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffPayController;
use App\Http\Controllers\InvestmentController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\MyMoneyController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\CoustomerGroupController;
use App\Http\Controllers\StockAdjustmentController;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    
    Route::get('/dokan/settings', [DokanController::class, 'edit'])->name('dokan.edit');
    Route::patch('/dokan/settings', [DokanController::class, 'update'])->name('dokan.update');

    Route::patch('/products/sync-quantity', [ProductController::class, 'syncQuantity'])->name('products.syncQuantity');
    Route::get('/price-list', [ProductController::class, 'priceList'])->name('products.price-list');
    Route::post('/products/bulk', [ProductController::class, 'bulkStore'])->name('products.bulk-store');
    Route::post('/products/group', [ProductController::class, 'group'])->name('products.group');
    Route::patch('/products/{product}/active', [ProductController::class, 'setActive'])->name('products.set-active');
    Route::resource('products', ProductController::class);
    Route::get('/coustomers/{coustomer}/prices', [CustomerPriceController::class, 'edit'])->name('coustomers.prices.edit');
    Route::put('/coustomers/{coustomer}/prices', [CustomerPriceController::class, 'update'])->name('coustomers.prices.update');
    Route::resource('coustomers', CoustomerController::class);
    Route::resource('coustomer-groups', CoustomerGroupController::class)->only(['store', 'update', 'destroy']);
    Route::resource('suppliers', SupplierController::class);
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status-update');
    Route::resource('orders', OrderController::class);
    Route::patch('/customer-orders/{customerOrder}/deliver', [CustomerOrderController::class, 'deliver'])->name('customer-orders.deliver');
    Route::patch('/customer-orders/{customerOrder}/cancel', [CustomerOrderController::class, 'cancel'])->name('customer-orders.cancel');
    Route::resource('customer-orders', CustomerOrderController::class)->except(['show']);
    Route::get('/sales/due', [SaleController::class, 'dueInvoices'])->name('sales.due');
    Route::get('/sales/invoice/pdf', [SaleController::class, 'downloadInvoice'])->name('sales.invoice.pdf');
    Route::patch('/sales/payment-status', [SaleController::class, 'updatePaymentStatus'])->name('sales.payment-status');
    Route::patch('/sales/sold-by', [SaleController::class, 'updateSoldBy'])->name('sales.sold-by');
    Route::resource('sales', SaleController::class);
    Route::resource('overhead-costs', OverheadCostController::class);
    Route::resource('stock-adjustments', StockAdjustmentController::class)->only(['index', 'store', 'destroy']);
    // Before the resource so "pay" isn't read as a staff id.
    Route::get('/staff/pay', [StaffPayController::class, 'index'])->name('staff.pay');
    Route::post('/staff/pay', [StaffPayController::class, 'store'])->name('staff.pay.store');
    Route::delete('/staff/pay/{staffPayment}', [StaffPayController::class, 'destroy'])->name('staff.pay.destroy');
    Route::resource('staff', StaffController::class);
    Route::resource('licenses', LicenseController::class)->except(['create', 'edit', 'show']);
    Route::resource('investments', InvestmentController::class)->except(['create', 'edit', 'show']);
    Route::get('/my-money', [MyMoneyController::class, 'show'])->name('my-money.show');
    Route::post('/my-money', [MyMoneyController::class, 'connect'])->middleware('throttle:10,1')->name('my-money.connect');
    Route::put('/my-money/accounts', [MyMoneyController::class, 'accounts'])->name('my-money.accounts');
    Route::post('/my-money/send', [MyMoneyController::class, 'sendNow'])->middleware('throttle:10,1')->name('my-money.send');
    Route::delete('/my-money', [MyMoneyController::class, 'disconnect'])->name('my-money.disconnect');
    Route::get('/reports/pnl', [ReportController::class, 'pnl'])->name('reports.pnl');
    Route::get('/reports/pnl/pdf', [ReportController::class, 'pnlPdf'])->name('reports.pnl.pdf');
    Route::get('/reports/pnl/excel', [ReportController::class, 'pnlExcel'])->name('reports.pnl.excel');
    Route::get('/seed-products', DemoController::class)->name('products.seed');
});

// Public store selling price catalog routes
Route::get('/{dokan:slug}/price-list', [ProductController::class, 'publicPriceList'])->name('dokans.price-list');
Route::get('/{dokan:slug}/price-list/pdf', [ProductController::class, 'downloadPdf'])->name('dokans.price-list.pdf');

require __DIR__.'/auth.php';
