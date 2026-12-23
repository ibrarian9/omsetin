<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\Admin\CatalogController as AdminCatalogController;
use App\Http\Controllers\Admin\CourierController as AdminCourierController;
use App\Http\Controllers\Admin\MenuAccessController;
use App\Http\Controllers\Admin\UserManagementController as AdminUserManagementController;
use App\Http\Controllers\AdDailyMetricController;
use App\Http\Controllers\AiOrderImportController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\CsGoogleContactsController;
use App\Http\Controllers\CsReportController;
use App\Http\Controllers\CsSalaryController;
use App\Http\Controllers\CsWhatsappChatController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExcelReportImportController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReturnTrackerController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamPerformanceController;
use Illuminate\Support\Facades\Route;

// Halaman Publik (tanpa login — terender langsung sebagai HTML untuk publik & verifikasi Google OAuth)
Route::get('/', [LegalController::class, 'home'])->name('home');
Route::get('/privacy-policy', [LegalController::class, 'privacyPolicy'])->name('legal.privacy');
Route::get('/terms-of-service', [LegalController::class, 'termsOfService'])->name('legal.terms');
Route::redirect('/privacy', '/privacy-policy', 301);
Route::redirect('/terms', '/terms-of-service', 301);

Route::middleware(['auth', 'verified'])->group(function () {
    // Team Switcher Context (selalu aktif untuk semua user berhak)
    Route::post('/team-context/switch', [TeamController::class, 'switchContext'])->name('team-context.switch');

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('menu:dashboard')
        ->name('dashboard');

    // Teams
    Route::middleware('menu:teams')->group(function () {
        Route::get('/teams', [TeamController::class, 'index'])->name('teams.index');
        Route::get('/teams/{team}', [TeamController::class, 'show'])->name('teams.show');
        Route::patch('/teams/{team}/members/{user}/toggle-jd', [TeamController::class, 'toggleJuniorDealer'])->name('teams.members.toggle-jd');
    });

    // Performance & Analytics
    Route::get('/performance/teams', [TeamPerformanceController::class, 'teams'])
        ->middleware('menu:performance_teams')
        ->name('performance.teams');
    Route::get('/performance/members', [TeamPerformanceController::class, 'members'])
        ->middleware('menu:performance_members')
        ->name('performance.members');
    Route::get('/analytics/products-regions', [AnalyticsController::class, 'productsAndRegions'])
        ->middleware('menu:analytics_products_regions')
        ->name('analytics.products-regions');

    // Report Chat Harian CS (Input & Pantau Closing Rate CS)
    Route::middleware('menu:cs_activity')->group(function () {
        Route::get('/cs-activity', [CsReportController::class, 'index'])->name('cs-activity.index');
        Route::post('/cs-activity/reports', [CsReportController::class, 'storeReport'])->name('cs-activity.reports.store');
        Route::delete('/cs-activity/reports/{report}', [CsReportController::class, 'destroyReport'])->name('cs-activity.reports.destroy');
    });

    // WA Business & ID Chat AI (Dapat diakses terpisah tanpa membuka menu input report/order)
    Route::middleware('menu:cs_wa_ai')->group(function () {
        Route::get('/wa-business', [CsReportController::class, 'waWorkspace'])->name('cs-activity.wa.workspace');
        Route::get('/cs-activity/wa/status', [CsWhatsappChatController::class, 'status'])->name('cs-activity.wa.status');
        Route::post('/cs-activity/wa/connect', [CsWhatsappChatController::class, 'connect'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.connect');
        Route::post('/cs-activity/wa/disconnect', [CsWhatsappChatController::class, 'disconnect'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.disconnect');
        Route::post('/cs-activity/wa/fetch-history', [CsWhatsappChatController::class, 'fetchHistory'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.fetch-history');
        Route::patch('/cs-activity/wa/cs-phone', [CsWhatsappChatController::class, 'updateCsPhone'])->name('cs-activity.wa.cs-phone.update');
        Route::get('/cs-activity/wa/preview-txt', [CsWhatsappChatController::class, 'previewBridgeTxt'])->name('cs-activity.wa.preview-txt');
        Route::post('/cs-activity/wa/analyze', [CsWhatsappChatController::class, 'analyzeAndStore'])
            ->middleware('throttle:ai-parse')
            ->name('cs-activity.wa.analyze');
        Route::post('/cs-activity/wa/sync-report', [CsWhatsappChatController::class, 'syncToDailyReport'])
            ->middleware('menu:cs_wa_ai,cs_activity')
            ->name('cs-activity.wa.sync-report');
        Route::get('/cs-activity/wa/exports/{export}/download-txt', [CsWhatsappChatController::class, 'downloadTxt'])->name('cs-activity.wa.exports.download-txt');
        Route::get('/cs-activity/wa/leads/export', [CsWhatsappChatController::class, 'exportSpreadsheet'])->name('cs-activity.wa.leads.export');
        Route::post('/cs-activity/wa/leads/bulk-destroy', [CsWhatsappChatController::class, 'bulkDestroyLeads'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.leads.bulk-destroy');
        Route::post('/cs-activity/wa/leads/destroy-all', [CsWhatsappChatController::class, 'destroyAllLeads'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.leads.destroy-all');
        Route::delete('/cs-activity/wa/leads/{lead}', [CsWhatsappChatController::class, 'destroyLead'])->name('cs-activity.wa.leads.destroy');
        Route::post('/cs-activity/wa/cs-phones/purge', [CsWhatsappChatController::class, 'destroyCsPhone'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.cs-phones.purge');

        // Auto-Save Kontak WA ke Google Contacts (OAuth + People API + VCF fallback)
        Route::get('/cs-activity/wa/google-contacts/connect', [CsGoogleContactsController::class, 'connect'])
            ->name('cs-activity.wa.google-contacts.connect');
        Route::post('/cs-activity/wa/google-contacts/disconnect', [CsGoogleContactsController::class, 'disconnect'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.google-contacts.disconnect');
        Route::patch('/cs-activity/wa/google-contacts/settings', [CsGoogleContactsController::class, 'updateSettings'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.google-contacts.settings');
        Route::post('/cs-activity/wa/google-contacts/preview', [CsGoogleContactsController::class, 'preview'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.google-contacts.preview');
        Route::post('/cs-activity/wa/google-contacts/sync', [CsGoogleContactsController::class, 'sync'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.google-contacts.sync');
        Route::post('/cs-activity/wa/google-contacts/download-vcf', [CsGoogleContactsController::class, 'downloadVcf'])
            ->middleware('throttle:wa-actions')
            ->name('cs-activity.wa.google-contacts.download-vcf');
    });

    // Input Order (Satuan, Batch, AI Paste Chat & Upload Excel .xlsx) — didefinisikan sebelum wildcard /orders/{order}
    Route::middleware('menu:orders_input')->group(function () {
        Route::get('/orders/excel-import', [ExcelReportImportController::class, 'index'])->name('orders.excel-import');
        Route::post('/orders/excel-import/preview', [ExcelReportImportController::class, 'preview'])->name('orders.excel-import.preview');
        Route::post('/orders/excel-import/execute', [ExcelReportImportController::class, 'import'])->name('orders.excel-import.execute');
        Route::get('/orders/ai-import', [AiOrderImportController::class, 'index'])->name('orders.ai-import');
        Route::post('/orders/ai-import/parse', [AiOrderImportController::class, 'parse'])
            ->middleware('throttle:ai-parse')
            ->name('orders.ai-import.parse');
        Route::post('/orders/ai-import/models', [AiOrderImportController::class, 'models'])
            ->middleware('throttle:ai-parse')
            ->name('orders.ai-import.models');
        Route::post('/orders/ai-import/settings', [AiOrderImportController::class, 'updateSettings'])->name('orders.ai-import.settings');
        Route::get('/orders/batch-create', [OrderController::class, 'batchCreate'])->name('orders.batch-create');
        Route::post('/orders/batch-store', [OrderController::class, 'batchStore'])->name('orders.batch-store');
        Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    });

    // Daftar Order & Detail/Aksi Order
    Route::middleware('menu:orders_list')->group(function () {
        Route::patch('/orders/bulk-status', [OrderController::class, 'bulkUpdateStatus'])->name('orders.bulk-status');
        Route::post('/orders/bulk-destroy', [OrderController::class, 'bulkDestroy'])->name('orders.bulk-destroy');
        Route::post('/orders/mark-transferred', [OrderController::class, 'markTransferred'])->name('orders.mark-transferred');
        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::patch('/orders/{order}', [OrderController::class, 'update'])->name('orders.update');
        Route::put('/orders/{order}', [OrderController::class, 'update']);
        Route::delete('/orders/{order}', [OrderController::class, 'destroy'])->name('orders.destroy');
        Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::patch('/orders/{order}/payment-method', [OrderController::class, 'updatePaymentMethod'])->name('orders.update-payment-method');
        Route::patch('/orders/{order}/checklist', [OrderController::class, 'updateChecklist'])->name('orders.update-checklist');
    });

    // Ads & Daily Spend
    Route::middleware('menu:ads_spend')->group(function () {
        Route::get('/ads/daily-analysis', [AdDailyMetricController::class, 'index'])->name('ads.daily-analysis');
        Route::post('/ads/daily-analysis/parse', [AdDailyMetricController::class, 'parse'])
            ->middleware('throttle:ai-parse')
            ->name('ads.daily-analysis.parse');
        Route::post('/ads/daily-analysis', [AdDailyMetricController::class, 'store'])->name('ads.daily-analysis.store');
        Route::post('/ads/daily-analysis/batch', [AdDailyMetricController::class, 'batchStore'])->name('ads.daily-analysis.batch-store');
        Route::patch('/ads/daily-analysis/{metric}/verify', [AdDailyMetricController::class, 'verify'])->name('ads.daily-analysis.verify');
        Route::delete('/ads/daily-analysis/{metric}', [AdDailyMetricController::class, 'destroy'])->name('ads.daily-analysis.destroy');
    });

    // Finance & Accounting
    Route::middleware('menu:finance_cod')->group(function () {
        Route::get('/finance/cod-reconciliation', [FinanceController::class, 'codReconciliation'])->name('finance.cod-reconciliation');
        Route::post('/finance/cod-reconciliation/reconcile-batch', [FinanceController::class, 'reconcileBatch'])->name('finance.cod-reconciliation.batch');
        Route::get('/finance/bonus-shipments', [FinanceController::class, 'bonusShipments'])->name('finance.bonus-shipments');
        Route::patch('/finance/bonus-shipments/{shipment}/status', [FinanceController::class, 'updateBonusStatus'])->name('finance.bonus-shipments.status');
    });

    // Gaji Kotor CS (Fleksibel per Tim & per CS)
    Route::middleware('menu:finance_cs_salary')->group(function () {
        Route::get('/finance/cs-salary', [CsSalaryController::class, 'index'])->name('finance.cs-salary');
        Route::put('/finance/cs-salary/config', [CsSalaryController::class, 'upsertConfig'])->name('finance.cs-salary.config.upsert');
        Route::delete('/finance/cs-salary/config/{config}', [CsSalaryController::class, 'resetConfig'])->name('finance.cs-salary.config.reset');
        Route::get('/finance/cs-salary/export', [CsSalaryController::class, 'exportCsv'])->name('finance.cs-salary.export');
    });

    // Tracker Return (Posisi Paket Return, Box & Sachet, Ongkir Balik, & Rekap Bulanan)
    Route::middleware('menu:return_tracker')->group(function () {
        Route::get('/returns', [ReturnTrackerController::class, 'index'])->name('returns.index');
        Route::post('/returns/ai-parse', [ReturnTrackerController::class, 'aiParse'])
            ->middleware('throttle:ai-parse')
            ->name('returns.ai-parse');
        Route::post('/returns/batch-store', [ReturnTrackerController::class, 'batchStore'])->name('returns.batch-store');
        Route::post('/returns', [ReturnTrackerController::class, 'store'])->name('returns.store');
        Route::post('/returns/sync-from-orders', [ReturnTrackerController::class, 'syncFromOrders'])->name('returns.sync-orders');
        Route::get('/returns/export', [ReturnTrackerController::class, 'exportCsv'])->name('returns.export');
        Route::patch('/returns/{returnShipment}', [ReturnTrackerController::class, 'update'])->name('returns.update');
        Route::patch('/returns/{returnShipment}/status', [ReturnTrackerController::class, 'updateStatus'])->name('returns.update-status');
        Route::delete('/returns/{returnShipment}', [ReturnTrackerController::class, 'destroy'])->name('returns.destroy');
    });

    // Products & Bundles
    Route::middleware('menu:products')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::patch('/products/{product}/pv', [ProductController::class, 'updateProductPv'])->name('products.update-pv');
        Route::patch('/product-bundles/{bundle}/pv', [ProductController::class, 'updateBundlePv'])->name('product-bundles.update-pv');
    });

    // Tutorial & FAQ
    Route::get('/tutorial', [GuideController::class, 'index'])
        ->middleware('menu:guide_tutorial')
        ->name('guide.tutorial');

    // Audit & Activity Logs
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])
        ->middleware('menu:activity_logs')
        ->name('activity-logs.index');

    // Profile & Account Security
    Route::middleware('menu:profile')->group(function () {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('/profile/google/connect', [GoogleAuthController::class, 'connect'])->name('profile.google.connect');
        Route::post('/profile/firebase/google/connect', [GoogleAuthController::class, 'firebaseConnect'])
            ->middleware('throttle:oauth-verify')
            ->name('profile.firebase.google.connect');
        Route::delete('/profile/google/disconnect', [GoogleAuthController::class, 'disconnect'])->name('profile.google.disconnect');
        Route::delete('/profile/other-browser-sessions', [ProfileController::class, 'destroyOtherSessions'])->name('profile.other-sessions.destroy');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    // Super Admin (Owner Only): Kelola Akun, Master Jasa Pengiriman, & Pembatasan Menu
    Route::prefix('admin/users')->name('admin.users.')->group(function () {
        Route::get('/', [AdminUserManagementController::class, 'index'])->name('index');
        Route::post('/', [AdminUserManagementController::class, 'store'])->name('store');
        Route::patch('/{user}', [AdminUserManagementController::class, 'update'])->name('update');
        Route::patch('/{user}/password', [AdminUserManagementController::class, 'updatePassword'])->name('password.update');
        Route::patch('/{user}/toggle-active', [AdminUserManagementController::class, 'toggleActive'])->name('toggle-active');
    });

    Route::prefix('admin/couriers')->name('admin.couriers.')->group(function () {
        Route::get('/', [AdminCourierController::class, 'index'])->name('index');
        Route::post('/', [AdminCourierController::class, 'store'])->name('store');
        Route::patch('/{courier}', [AdminCourierController::class, 'update'])->name('update');
        Route::patch('/{courier}/toggle', [AdminCourierController::class, 'toggle'])->name('toggle');
        Route::delete('/{courier}', [AdminCourierController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('admin/catalog')->name('admin.catalog.')->group(function () {
        Route::get('/', [AdminCatalogController::class, 'index'])->name('index');
        Route::post('/bundles', [AdminCatalogController::class, 'storeBundle'])->name('bundles.store');
        Route::patch('/bundles/{bundle}', [AdminCatalogController::class, 'updateBundle'])->name('bundles.update');
        Route::patch('/bundles/{bundle}/toggle', [AdminCatalogController::class, 'toggleBundle'])->name('bundles.toggle');
        Route::delete('/bundles/{bundle}', [AdminCatalogController::class, 'destroyBundle'])->name('bundles.destroy');
        Route::post('/products', [AdminCatalogController::class, 'storeProduct'])->name('products.store');
        Route::patch('/products/{product}', [AdminCatalogController::class, 'updateProduct'])->name('products.update');
        Route::patch('/products/{product}/toggle', [AdminCatalogController::class, 'toggleProduct'])->name('products.toggle');
        Route::delete('/products/{product}', [AdminCatalogController::class, 'destroyProduct'])->name('products.destroy');
    });

    Route::prefix('admin/menu-access')->name('admin.menu-access.')->group(function () {
        Route::get('/', [MenuAccessController::class, 'index'])->name('index');
        Route::patch('/roles/{roleKey}', [MenuAccessController::class, 'updateRole'])->name('roles.update');
        Route::patch('/users/{user}', [MenuAccessController::class, 'updateUser'])->name('users.update');
    });
});

require __DIR__.'/auth.php';
