<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AdDailyMetricController;
use App\Http\Controllers\AdvertiserJdController;
use App\Http\Controllers\AiOrderImportController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\CsReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TeamPerformanceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // Team Switcher Context
    Route::post('/team-context/switch', [TeamController::class, 'switchContext'])->name('team-context.switch');

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Teams
    Route::get('/teams', [TeamController::class, 'index'])->name('teams.index');
    Route::get('/teams/{team}', [TeamController::class, 'show'])->name('teams.show');
    Route::patch('/teams/{team}/members/{user}/toggle-jd', [TeamController::class, 'toggleJuniorDealer'])->name('teams.members.toggle-jd');

    // Performance & Analytics
    Route::get('/performance/teams', [TeamPerformanceController::class, 'teams'])->name('performance.teams');
    Route::get('/performance/members', [TeamPerformanceController::class, 'members'])->name('performance.members');
    Route::get('/analytics/products-regions', [AnalyticsController::class, 'productsAndRegions'])->name('analytics.products-regions');

    // Report Chat Harian CS
    Route::get('/cs-activity', [CsReportController::class, 'index'])->name('cs-activity.index');
    Route::post('/cs-activity/reports', [CsReportController::class, 'storeReport'])->name('cs-activity.reports.store');
    Route::delete('/cs-activity/reports/{report}', [CsReportController::class, 'destroyReport'])->name('cs-activity.reports.destroy');

    // Portal Advertiser & Junior Dealer (JD) - Penjualan, Order, Iklan & Pencatatan Cair Profit
    Route::get('/advertiser-jd', [AdvertiserJdController::class, 'index'])->name('advertiser-jd.index');
    Route::post('/advertiser-jd/mark-transferred', [AdvertiserJdController::class, 'markTransferred'])->name('advertiser-jd.mark-transferred');

    // Orders & AI Order Import (9Router)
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
    Route::patch('/orders/bulk-status', [OrderController::class, 'bulkUpdateStatus'])->name('orders.bulk-status');
    Route::post('/orders/bulk-destroy', [OrderController::class, 'bulkDestroy'])->name('orders.bulk-destroy');
    Route::resource('orders', OrderController::class)->only(['index', 'create', 'store', 'show', 'update', 'destroy']);
    Route::patch('/orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
    Route::patch('/orders/{order}/payment-method', [OrderController::class, 'updatePaymentMethod'])->name('orders.update-payment-method');
    Route::patch('/orders/{order}/checklist', [OrderController::class, 'updateChecklist'])->name('orders.update-checklist');

    // Ads & Daily Spend
    Route::get('/ads/daily-analysis', [AdDailyMetricController::class, 'index'])->name('ads.daily-analysis');
    Route::post('/ads/daily-analysis/parse', [AdDailyMetricController::class, 'parse'])
        ->middleware('throttle:ai-parse')
        ->name('ads.daily-analysis.parse');
    Route::post('/ads/daily-analysis', [AdDailyMetricController::class, 'store'])->name('ads.daily-analysis.store');
    Route::post('/ads/daily-analysis/batch', [AdDailyMetricController::class, 'batchStore'])->name('ads.daily-analysis.batch-store');
    Route::patch('/ads/daily-analysis/{metric}/verify', [AdDailyMetricController::class, 'verify'])->name('ads.daily-analysis.verify');
    Route::delete('/ads/daily-analysis/{metric}', [AdDailyMetricController::class, 'destroy'])->name('ads.daily-analysis.destroy');

    // Finance & Accounting
    Route::get('/finance/cod-reconciliation', [FinanceController::class, 'codReconciliation'])->name('finance.cod-reconciliation');
    Route::post('/finance/cod-reconciliation/reconcile-batch', [FinanceController::class, 'reconcileBatch'])->name('finance.cod-reconciliation.batch');
    Route::get('/finance/bonus-shipments', [FinanceController::class, 'bonusShipments'])->name('finance.bonus-shipments');
    Route::patch('/finance/bonus-shipments/{shipment}/status', [FinanceController::class, 'updateBonusStatus'])->name('finance.bonus-shipments.status');

    // Products & Bundles
    Route::get('/products', [ProductController::class, 'index'])->name('products.index');

    // Tutorial & FAQ
    Route::get('/tutorial', [GuideController::class, 'index'])->name('guide.tutorial');

    // Audit & Activity Logs
    Route::get('/activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

    // Profile & Account Security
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

require __DIR__.'/auth.php';
