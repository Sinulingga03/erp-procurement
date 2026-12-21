<?php

use App\Http\Controllers\Api\SilloController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InertiaPageBootController;
use App\Http\Controllers\LogsController;
use App\Http\Controllers\MasterData\CompanyController;
use App\Http\Controllers\MasterData\CurrencyController;
use App\Http\Controllers\MasterData\UnitController;
use App\Http\Controllers\MasterData\UserController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\Procurement\ItemPriceController;
use App\Http\Controllers\Procurement\PriceOptionController;
use App\Http\Controllers\Procurement\RequestController;
use App\Http\Controllers\Procurement\RequestExtractionController;
use App\Http\Controllers\Procurement\RequestRemarkColumnController;
use App\Http\Controllers\ProfileController;
use App\Models\User;
use App\Support\StaffRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('dashboard');
    }

    return redirect()->route('login');
});

// Bootstrap payload halaman Inertia: token sesi, sekali pakai, kedaluwarsa 120 detik.
// Dipakai karena props halaman tidak lagi ditulis ke atribut data-page (#app).
Route::get('/inertia/page/{token}', InertiaPageBootController::class)
    ->middleware('throttle:180,1')
    ->name('inertia.page.boot');

// Login pintas untuk pengujian lokal. Wajib menyertakan ?token=... yang cocok
// dengan DEV_LOGIN_TOKEN di .env, karena host ini juga diakses lewat LAN.
if (app()->isLocal() && config('app.dev_login_token')) {
    Route::get('/dev-login', function (Request $request) {
        abort_unless(
            hash_equals((string) config('app.dev_login_token'), (string) $request->query('token')),
            404
        );

        $u = User::where('email', 'doski@sillo.group')->first() ?? User::first();
        if ($u) {
            auth()->login($u);
        }

        return redirect()->route('dashboard');
    })->middleware('throttle:10,1');
}

Route::get('/dashboard', [DashboardController::class, '__invoke'])
    ->middleware(['auth', 'verified', StaffRoles::middleware()])
    ->name('dashboard');
Route::get('/dashboard/activities/export', [DashboardController::class, 'exportActivities'])
    ->middleware(['auth', 'verified', StaffRoles::middleware()])
    ->name('dashboard.activities.export');

Route::middleware('auth')->group(function () {
    // Role internal yang boleh melihat modul dokumen/print (bukan user tanpa role).
    $staff = StaffRoles::middleware();

    Route::get('/logs', [LogsController::class, 'index'])->middleware($staff)->name('logs.index');
    Route::get('/logs/export', [LogsController::class, 'export'])->middleware($staff)->name('logs.export');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Master Data
    // Baca (index/show) untuk semua role internal; tulis hanya admin master data.
    $masterRead = StaffRoles::middleware();
    $masterWrite = 'role:super-admin|it-admin|admin-procurement';
    Route::resource('companies', CompanyController::class)->middleware('role:super-admin|it-admin|finance-admin');
    Route::patch('companies/{company}/toggle-active', [CompanyController::class, 'toggleActive'])->name('companies.toggle-active')->middleware('role:super-admin|it-admin|finance-admin');
    foreach (['customers', 'vessels', 'vendors', 'items'] as $master) {
        // Tulis didaftarkan lebih dulu supaya /create tidak tertelan rute /{id}.
        Route::resource($master, 'App\\Http\\Controllers\\MasterData\\'.ucfirst($master === 'items' ? 'item' : rtrim($master, 's')).'Controller')
            ->except(['index', 'show'])->middleware($masterWrite);
        Route::resource($master, 'App\\Http\\Controllers\\MasterData\\'.ucfirst($master === 'items' ? 'item' : rtrim($master, 's')).'Controller')
            ->only(['index', 'show'])->middleware($masterRead);
    }
    Route::resource('units', UnitController::class)->middleware('role:super-admin|it-admin|finance-admin');
    Route::resource('currencies', CurrencyController::class)->only(['index', 'store', 'update', 'destroy'])->middleware('role:super-admin|it-admin|finance-admin');

    // Kelola user: hanya super-admin dan it-admin.
    Route::middleware('role:super-admin|it-admin')->group(function () {
        Route::patch('users/{user}/verify', [UserController::class, 'verify'])->name('users.verify');
        Route::patch('users/approval-threshold', [UserController::class, 'updateApprovalThreshold'])->name('users.approval-threshold');
        Route::resource('users', UserController::class)->except(['show', 'create', 'edit']);
    });

    // Procurement Flow
    Route::post('requests/upload-pdf', [RequestExtractionController::class, 'upload'])->name('requests.upload-pdf');
    Route::get('requests/{request}/extraction-status', [RequestExtractionController::class, 'status'])->name('requests.extraction-status');
    Route::get('requests/{request}/review', [RequestExtractionController::class, 'review'])->name('requests.review');
    Route::get('requests/{request}/source-pdf', [RequestExtractionController::class, 'sourcePdf'])->name('requests.source-pdf');
    Route::get('requests/{request}/source-preview', [RequestExtractionController::class, 'sourcePreview'])->name('requests.source-preview');
    Route::post('requests/{request}/confirm-extraction', [RequestExtractionController::class, 'confirm'])->name('requests.confirm-extraction');
    Route::get('requests/master-data', [RequestController::class, 'masterData'])->name('requests.master-data')->middleware($staff);
    Route::get('requests/search-items', [RequestController::class, 'searchItems'])->name('requests.search-items')->middleware($staff);
    Route::get('requests/search-vendors', [RequestController::class, 'searchVendors'])->name('requests.search-vendors')->middleware($staff);
    Route::get('requests/price-suggestions', [RequestController::class, 'priceSuggestions'])->name('requests.price-suggestions')->middleware($staff);
    Route::get('item-prices', [ItemPriceController::class, 'index'])->name('item-prices.index')->middleware($staff);
    Route::get('item-prices/export', [ItemPriceController::class, 'export'])->name('item-prices.export')->middleware($staff);
    Route::get('item-prices/options', [ItemPriceController::class, 'options'])->name('item-prices.options')->middleware($staff);
    Route::resource('requests', RequestController::class);
    Route::get('requests/{request}/detail', [RequestController::class, 'detail'])->name('requests.detail');
    Route::patch('requests/{request}/header', [RequestController::class, 'updateHeader'])->name('requests.header.update');
    Route::patch('requests/{request}/request-number', [RequestController::class, 'updateRequestNumber'])->name('requests.number.update');
    Route::post('requests/{request}/items', [RequestController::class, 'storeItem'])->name('requests.items.store');
    Route::post('requests/{request}/items/{item}/split', [RequestController::class, 'splitItem'])->name('requests.items.split');
    Route::post('requests/{request}/items/{item}/unsplit', [RequestController::class, 'unsplitItem'])->name('requests.items.unsplit');
    Route::patch('requests/{request}/items/{item}', [RequestController::class, 'updateItem'])->name('requests.items.update');
    Route::delete('requests/{request}/items/{item}', [RequestController::class, 'destroyItem'])->name('requests.items.destroy');
    Route::post('requests/{request}/transition', [RequestController::class, 'transition'])->name('requests.transition');
    Route::patch('requests/{request}/owner', [RequestController::class, 'changeOwner'])->name('requests.owner.update');
    Route::post('requests/{request}/items/assign-pic', [RequestController::class, 'bulkAssignItemPic'])->name('requests.items.assign-pic');

    // Request Attachments
    Route::post('requests/{request}/attachments', [RequestController::class, 'storeAttachment'])->name('requests.attachments.store');
    Route::delete('requests/{request}/attachments/{attachment}', [RequestController::class, 'destroyAttachment'])->name('requests.attachments.destroy');
    Route::get('requests/{request}/attachments/{attachment}', [RequestController::class, 'showAttachment'])->name('requests.attachments.show');

    Route::post('requests/{procurementRequest}/remark-columns', [RequestRemarkColumnController::class, 'store'])->name('requests.remark-columns.store');
    Route::patch('requests/{procurementRequest}/remark-columns/{column}', [RequestRemarkColumnController::class, 'update'])->name('requests.remark-columns.update');
    Route::delete('requests/{procurementRequest}/remark-columns/{column}', [RequestRemarkColumnController::class, 'destroy'])->name('requests.remark-columns.destroy');
    Route::post('requests/{procurementRequest}/items/{item}/remarks', [RequestRemarkColumnController::class, 'updateItemRemark'])->name('requests.items.remarks.update');

    Route::post('requests/{procurementRequest}/items/{item}/price-options', [PriceOptionController::class, 'store'])->name('requests.items.price-options.store');
    Route::patch('requests/{procurementRequest}/price-options/{option}/select', [PriceOptionController::class, 'select'])->name('requests.price-options.select');
    Route::patch('requests/{procurementRequest}/price-options/{option}', [PriceOptionController::class, 'update'])->name('requests.price-options.update');
    Route::delete('requests/{procurementRequest}/price-options/{option}', [PriceOptionController::class, 'destroy'])->name('requests.price-options.destroy');
    Route::post('requests/{procurementRequest}/price-options/{option}/attachments', [PriceOptionController::class, 'storeAttachment'])->name('requests.price-options.attachments.store');
    Route::delete('requests/{procurementRequest}/price-options/{option}/attachments/{attachment}', [PriceOptionController::class, 'destroyAttachment'])->name('requests.price-options.attachments.destroy');
    Route::get('requests/{procurementRequest}/price-options/{option}/attachments/{attachment}', [PriceOptionController::class, 'showAttachment'])->name('requests.price-options.attachments.show');

    // Modul dokumen: baca untuk semua role internal, tulis sesuai tanggung jawab modul.
    $docWrite = [
        'quotations' => ['QuotationController', 'super-admin|admin-procurement|pic-purchasing'],
        'customer-pos' => ['CustomerPoController', 'super-admin|admin-procurement'],
        'vendor-prs' => ['VendorPrController', 'super-admin|admin-procurement'],
        'vendor-quotations' => ['VendorQuotationController', 'super-admin|admin-procurement'],
        'vendor-pos' => ['VendorPoController', 'super-admin|admin-procurement|finance-admin'],
        'vendor-invoices' => ['VendorInvoiceController', 'super-admin|finance-admin|finance'],
        'goods-receipts' => ['GoodsReceiptController', 'super-admin|logistik'],
        'delivery-orders' => ['DeliveryOrderController', 'super-admin|logistik'],
        'deliveries' => ['DeliveryController', 'super-admin|logistik'],
        'customer-invoices' => ['CustomerInvoiceController', 'super-admin|finance-admin|finance'],
    ];
    foreach ($docWrite as $slug => [$controller, $writeRoles]) {
        Route::resource($slug, 'App\\Http\\Controllers\\Procurement\\'.$controller)
            ->except(['index', 'show'])->middleware('role:'.$writeRoles);
        Route::resource($slug, 'App\\Http\\Controllers\\Procurement\\'.$controller)
            ->only(['index', 'show'])->middleware($staff);
    }

    // Tukar Faktur: modul sementara disembunyikan, hanya it-admin (dan super-admin).
    Route::middleware('role:super-admin|it-admin')->group(function () {
        Route::resource('tukar-fakturs', 'App\\Http\\Controllers\\Procurement\\TukarFakturController');
        Route::get('print/tukar-faktur/{tukarFaktur}', [PrintController::class, 'tukarFaktur'])->name('print.tukar-faktur');
    });

    // Print routes
    Route::middleware($staff)->group(function () {
        Route::get('print/request/{request}', [PrintController::class, 'request'])->name('print.request');
        Route::get('print/request-quotation/{request}', [PrintController::class, 'requestQuotation'])->name('print.request-quotation');
        Route::get('print/request-rfq/{request}', [PrintController::class, 'requestRfq'])->name('print.request-rfq');
        Route::get('print/quotation/{quotation}', [PrintController::class, 'quotation'])->name('print.quotation');
        Route::get('print/customer-po/{customerPo}', [PrintController::class, 'customerPo'])->name('print.customer-po');
        Route::get('print/vendor-pr/{vendorPr}', [PrintController::class, 'vendorPr'])->name('print.vendor-pr');
        Route::get('print/vendor-quotation/{vendorQuotation}', [PrintController::class, 'vendorQuotation'])->name('print.vendor-quotation');
        Route::get('print/vendor-po/{vendorPo}', [PrintController::class, 'vendorPo'])->name('print.vendor-po');
        Route::get('print/goods-receipt/{goodsReceipt}', [PrintController::class, 'goodsReceipt'])->name('print.goods-receipt');
        Route::get('print/vendor-invoice/{vendorInvoice}', [PrintController::class, 'vendorInvoice'])->name('print.vendor-invoice');
        Route::get('print/delivery-order/{deliveryOrder}', [PrintController::class, 'deliveryOrder'])->name('print.delivery-order');
        Route::get('print/customer-invoice/{customerInvoice}', [PrintController::class, 'customerInvoice'])->name('print.customer-invoice');
    });

    // Sillo API
    Route::get('api/sillo/search', [SilloController::class, 'search'])->name('api.sillo.search')->middleware($staff);
});

require __DIR__.'/auth.php';
