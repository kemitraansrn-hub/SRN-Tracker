<?php

use App\Http\Controllers\ArController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BuybackRequestController;
use App\Http\Controllers\BuybackSettingController;
use App\Http\Controllers\CpCaseController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataDevelopmentController;
use App\Http\Controllers\DataHealthController;
use App\Http\Controllers\DevelopmentModuleController;
use App\Http\Controllers\FollowupLogController;
use App\Http\Controllers\ForecastController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\KpiPartnershipComplianceController;
use App\Http\Controllers\MitraController;
use App\Http\Controllers\NpdProductController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PoinController;
use App\Http\Controllers\PoinRedemptionController;
use App\Http\Controllers\PriceAdjustmentRequestController;
use App\Http\Controllers\ProdukController;
use App\Http\Controllers\RewardCatalogController;
use App\Http\Controllers\RunRateTargetController;
use App\Http\Controllers\SalesDraftController;
use App\Http\Controllers\SegmentasiController;
use App\Http\Controllers\SpecialDealController;
use App\Http\Controllers\TakedownBandingController;
use App\Http\Controllers\TierTargetController;
use App\Http\Controllers\TrendController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WeekPeriodController;
use App\Http\Controllers\WeeklyPlanController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware(['auth', \App\Http\Middleware\RestrictFinanceAccess::class])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/new-mitra/{mitra}/toggle', [DashboardController::class, 'toggleNewMitra'])
        ->middleware('role:admin')->name('dashboard.toggle-new-mitra');
    Route::post('/dashboard/omset-parsial', [\App\Http\Controllers\OmsetParsialController::class, 'update'])
        ->middleware('role:admin')->name('omset-parsial.update');
    Route::delete('/dashboard/omset-parsial', [\App\Http\Controllers\OmsetParsialController::class, 'destroy'])
        ->middleware('role:admin')->name('omset-parsial.destroy');
    Route::get('/dashboard/akuisisi-channel-performance/download', [DashboardController::class, 'downloadAkuisisiChannelPerformance'])
        ->name('dashboard.akuisisi-channel-performance.download');
    Route::get('/trend', [TrendController::class, 'index'])->name('trend.index');
    Route::prefix('action-plan')->name('action-plan.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ActionPlanController::class, 'index'])->name('index');
        Route::get('/file', [\App\Http\Controllers\ActionPlanController::class, 'show'])->name('show');
        Route::post('/', [\App\Http\Controllers\ActionPlanController::class, 'store'])->middleware('role:admin')->name('store');
        Route::delete('/{actionPlan}', [\App\Http\Controllers\ActionPlanController::class, 'destroy'])->middleware('role:admin')->name('destroy');
    });
    Route::get('/cek-trend-sku', [\App\Http\Controllers\CekTrendSkuController::class, 'index'])->name('cek-trend-sku.index');
    Route::get('/omset-bulanan', [\App\Http\Controllers\OmsetBulananController::class, 'index'])->name('omset-bulanan.index');
    Route::get('/sales-overview', [\App\Http\Controllers\SalesOverviewController::class, 'index'])->name('sales-overview.index');
    Route::post('/trend/dashboard-card', [TrendController::class, 'saveDashboardCard'])
        ->middleware('role:admin')->name('trend.saveDashboardCard');
    Route::get('/segmentasi/{segmen}', [SegmentasiController::class, 'show'])->name('segmentasi.show');
    Route::get('/weekly-plan', [WeeklyPlanController::class, 'index'])->name('weekly-plan.index');
    Route::get('/weekly-plan/export', [WeeklyPlanController::class, 'export'])->name('weekly-plan.export');
    Route::post('/weekly-plan/target/{targetBulanan}', [WeeklyPlanController::class, 'updateTarget'])
        ->middleware('role:admin')->name('weekly-plan.target.update');

    Route::prefix('forecast')->name('forecast.')->group(function () {
        Route::get('/', [ForecastController::class, 'index'])->name('index');
        Route::post('/', [ForecastController::class, 'store'])->name('store');
        Route::delete('/{forecastRo}', [ForecastController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('ar')->name('ar.')->group(function () {
        Route::get('/', [ArController::class, 'index'])->name('index');
        Route::get('/export', [ArController::class, 'export'])->name('export');
        Route::post('/', [ArController::class, 'store'])->middleware('role:admin')->name('store');
        Route::put('/{arReceivable}', [ArController::class, 'update'])->middleware('role:admin')->name('update');
        Route::post('/{arReceivable}/bayar', [ArController::class, 'pay'])->name('pay');
        Route::delete('/payment/{payment}', [ArController::class, 'deletePayment'])->name('payment.destroy');
        Route::delete('/{arReceivable}', [ArController::class, 'destroy'])->middleware('role:admin')->name('destroy');
    });

    Route::middleware('role:admin')->prefix('produk')->name('produk.')->group(function () {
        Route::get('/', [ProdukController::class, 'index'])->name('index');
        Route::post('/', [ProdukController::class, 'store'])->name('store');
        Route::put('/{produk}', [ProdukController::class, 'update'])->name('update');
        Route::delete('/{produk}', [ProdukController::class, 'destroy'])->name('destroy');
        Route::get('/notifikasi', [ProdukController::class, 'notifications'])->name('notifications');
        Route::post('/notifikasi/{produk}/baca', [ProdukController::class, 'markReviewed'])->name('mark-reviewed');
        Route::post('/notifikasi/baca-semua', [ProdukController::class, 'markAllReviewed'])->name('mark-all-reviewed');
    });

    Route::prefix('buyback')->name('buyback.')->group(function () {
        Route::get('/', [BuybackRequestController::class, 'index'])->name('index');
        Route::middleware('role:admin,kae,head')->group(function () {
            Route::get('/create', [BuybackRequestController::class, 'create'])->name('create');
            Route::post('/', [BuybackRequestController::class, 'store'])->name('store');
            Route::get('/{buybackRequest}/edit', [BuybackRequestController::class, 'edit'])->name('edit');
            Route::put('/{buybackRequest}', [BuybackRequestController::class, 'update'])->name('update');
            Route::delete('/{buybackRequest}', [BuybackRequestController::class, 'destroy'])->name('destroy');
        });
        Route::post('/{buybackRequest}/approve', [BuybackRequestController::class, 'approve'])->middleware('role:admin,head,finance')->name('approve');
        Route::get('/{buybackRequest}', [BuybackRequestController::class, 'show'])->name('show');
    });

    Route::get('/poin', [PoinController::class, 'index'])->name('poin.index');

    Route::middleware('role:admin')->prefix('reward')->name('reward.')->group(function () {
        Route::get('/', [RewardCatalogController::class, 'index'])->name('index');
        Route::post('/', [RewardCatalogController::class, 'store'])->name('store');
        Route::put('/{reward}', [RewardCatalogController::class, 'update'])->name('update');
        Route::delete('/{reward}', [RewardCatalogController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('penukaran-poin')->name('poin-redemption.')->group(function () {
        Route::get('/', [PoinRedemptionController::class, 'index'])->name('index');
        Route::get('/export', [PoinRedemptionController::class, 'export'])->name('export');
        Route::get('/create', [PoinRedemptionController::class, 'create'])->name('create');
        Route::post('/', [PoinRedemptionController::class, 'store'])->name('store');
        Route::get('/{poinRedemption}/edit', [PoinRedemptionController::class, 'edit'])->name('edit');
        Route::put('/{poinRedemption}', [PoinRedemptionController::class, 'update'])->name('update');
        Route::delete('/{poinRedemption}', [PoinRedemptionController::class, 'destroy'])->name('destroy');
        Route::post('/{poinRedemption}/approve', [PoinRedemptionController::class, 'approve'])->middleware('role:admin,head,finance')->name('approve');
    });

    Route::prefix('input-penjualan')->name('sales-draft.')->group(function () {
        Route::get('/', [SalesDraftController::class, 'index'])->name('index');
        Route::get('/create', [SalesDraftController::class, 'create'])->name('create');
        Route::post('/', [SalesDraftController::class, 'store'])->name('store');
        Route::get('/{salesDraft}/edit', [SalesDraftController::class, 'edit'])->name('edit');
        Route::put('/{salesDraft}', [SalesDraftController::class, 'update'])->name('update');
        Route::delete('/{salesDraft}', [SalesDraftController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('data-development')->name('data-development.')->group(function () {
        Route::get('/', [DataDevelopmentController::class, 'index'])->name('index');
        Route::get('/download', [DataDevelopmentController::class, 'download'])->name('download');
        Route::post('/', [DataDevelopmentController::class, 'store'])->middleware('role:admin')->name('store');
    });

    Route::prefix('assignment')->name('assignment.')->group(function () {
        Route::get('/', [AssignmentController::class, 'index'])->name('index');
        Route::get('/download', [AssignmentController::class, 'download'])->name('download');
        Route::post('/', [AssignmentController::class, 'store'])->name('store');
        Route::post('/{mitraAssignment}/reschedule', [AssignmentController::class, 'reschedule'])->name('reschedule');
        Route::post('/{mitraAssignment}/complete', [AssignmentController::class, 'complete'])->name('complete');
        Route::delete('/{mitraAssignment}', [AssignmentController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('tracking-webinar')->name('tracking-webinar.')->group(function () {
        Route::get('/', [\App\Http\Controllers\WebinarController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\WebinarController::class, 'store'])->name('store');
        Route::get('/{webinar}/edit', [\App\Http\Controllers\WebinarController::class, 'edit'])->name('edit');
        Route::put('/{webinar}', [\App\Http\Controllers\WebinarController::class, 'update'])->name('update');
        Route::delete('/{webinar}', [\App\Http\Controllers\WebinarController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('one-on-one')->name('one-on-one.')->group(function () {
        Route::get('/', [\App\Http\Controllers\OneOnOneController::class, 'index'])->name('index');
        Route::get('/download', [\App\Http\Controllers\OneOnOneController::class, 'download'])->name('download');
        Route::post('/', [\App\Http\Controllers\OneOnOneController::class, 'store'])->name('store');
        Route::post('/{oneOnOne}/reschedule', [\App\Http\Controllers\OneOnOneController::class, 'reschedule'])->name('reschedule');
        Route::post('/{oneOnOne}/complete', [\App\Http\Controllers\OneOnOneController::class, 'complete'])->name('complete');
        Route::delete('/{oneOnOne}', [\App\Http\Controllers\OneOnOneController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('akuisisi/tracking-referral')->name('akuisisi-referral.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AkuisisiReferralController::class, 'index'])->name('index');
        Route::get('/download', [\App\Http\Controllers\AkuisisiReferralController::class, 'download'])->name('download');
        Route::post('/', [\App\Http\Controllers\AkuisisiReferralController::class, 'store'])->middleware('role:admin')->name('store');
        Route::post('/{akuisisiReferral}/tahap', [\App\Http\Controllers\AkuisisiReferralController::class, 'updateTahap'])->middleware('role:admin')->name('tahap.update');
        Route::delete('/{akuisisiReferral}', [\App\Http\Controllers\AkuisisiReferralController::class, 'destroy'])->middleware('role:admin')->name('destroy');
        Route::get('/{akuisisiReferral}/print-im', [\App\Http\Controllers\AkuisisiReferralController::class, 'printIm'])->middleware('role:admin')->name('print-im');
    });

    Route::prefix('akuisisi/pengakuisisi')->name('pengakuisisi.')->group(function () {
        Route::get('/', [\App\Http\Controllers\PengakuisisiController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\PengakuisisiController::class, 'store'])->middleware('role:admin')->name('store');
        Route::put('/{pengakuisisi}', [\App\Http\Controllers\PengakuisisiController::class, 'update'])->middleware('role:admin')->name('update');
        Route::delete('/{pengakuisisi}', [\App\Http\Controllers\PengakuisisiController::class, 'destroy'])->middleware('role:admin')->name('destroy');
    });

    // Akuisisi > Database Lead -- CRM lead calon mitra (diporting dari app
    // standalone PartnerAcquire CRM). Lihat GET kebuka semua role kecuali
    // kae (sama kayak akuisisi-referral/pengakuisisi), mutasi dibatasi
    // hasAdminAccess() (role:admin -- otomatis juga meloloskan Head/
    // Manager/Supervisor, lihat EnsureUserHasRole, bukan grup Admin sidebar).
    Route::prefix('akuisisi/leads')->name('akuisisi-leads.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AkuisisiLeadController::class, 'index'])->name('index');
        Route::get('/download', [\App\Http\Controllers\AkuisisiLeadController::class, 'download'])->name('download');
        Route::get('/create', [\App\Http\Controllers\AkuisisiLeadController::class, 'create'])->middleware('role:admin')->name('create');
        Route::post('/', [\App\Http\Controllers\AkuisisiLeadController::class, 'store'])->middleware('role:admin')->name('store');
        Route::get('/{lead}', [\App\Http\Controllers\AkuisisiLeadController::class, 'show'])->name('show');
        Route::get('/{lead}/edit', [\App\Http\Controllers\AkuisisiLeadController::class, 'edit'])->middleware('role:admin')->name('edit');
        Route::put('/{lead}', [\App\Http\Controllers\AkuisisiLeadController::class, 'update'])->middleware('role:admin')->name('update');
        Route::delete('/{lead}', [\App\Http\Controllers\AkuisisiLeadController::class, 'destroy'])->middleware('role:admin')->name('destroy');
        Route::post('/{lead}/restore', [\App\Http\Controllers\AkuisisiLeadController::class, 'restore'])->withTrashed()->middleware('role:admin')->name('restore');
        Route::post('/{lead}/followups', [\App\Http\Controllers\AkuisisiFollowupController::class, 'store'])->middleware('role:admin')->name('followups.store');
    });

    Route::prefix('akuisisi/followups')->name('akuisisi-leads.followups.')->group(function () {
        Route::get('/{followup}/edit', [\App\Http\Controllers\AkuisisiFollowupController::class, 'edit'])->middleware('role:admin')->name('edit');
        Route::put('/{followup}', [\App\Http\Controllers\AkuisisiFollowupController::class, 'update'])->middleware('role:admin')->name('update');
        Route::delete('/{followup}', [\App\Http\Controllers\AkuisisiFollowupController::class, 'destroy'])->middleware('role:admin')->name('destroy');
    });

    // Import lead (baru atau migrasi data lama) -- seluruh alur mutasi, jadi role:admin semua.
    // Akuisisi > Performa Channel -- input manual Lead/Prospect/Closing/
    // Biaya/Investasi Mitra per channel per bulan, sumber Dashboard >
    // Akuisisi. Akses sama kayak akuisisi-leads (GET semua role kecuali
    // kae, mutasi hasAdminAccess()).
    Route::prefix('akuisisi/performa-channel')->name('akuisisi-channel-performance.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AkuisisiChannelPerformanceController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\AkuisisiChannelPerformanceController::class, 'store'])->middleware('role:admin')->name('store');
    });

    Route::middleware('role:admin')->prefix('akuisisi/leads-imports')->name('akuisisi-leads.imports.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AkuisisiImportController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\AkuisisiImportController::class, 'create'])->name('create');
        Route::get('/template', [\App\Http\Controllers\AkuisisiImportController::class, 'template'])->name('template');
        Route::post('/', [\App\Http\Controllers\AkuisisiImportController::class, 'upload'])->name('upload');
        Route::get('/pending/{token}', [\App\Http\Controllers\AkuisisiImportController::class, 'preview'])->whereUuid('token')->name('preview');
        Route::get('/pending/{token}/errors', [\App\Http\Controllers\AkuisisiImportController::class, 'pendingErrors'])->whereUuid('token')->name('pending-errors');
        Route::post('/pending/{token}', [\App\Http\Controllers\AkuisisiImportController::class, 'confirm'])->whereUuid('token')->name('confirm');
        Route::delete('/pending/{token}', [\App\Http\Controllers\AkuisisiImportController::class, 'cancel'])->whereUuid('token')->name('cancel');
        Route::get('/{batch}', [\App\Http\Controllers\AkuisisiImportController::class, 'show'])->whereNumber('batch')->name('show');
        Route::get('/{batch}/errors', [\App\Http\Controllers\AkuisisiImportController::class, 'errors'])->whereNumber('batch')->name('errors');
    });

    Route::middleware('role:admin')->prefix('pengaturan/minggu')->name('pengaturan.')->group(function () {
        Route::get('/', [WeekPeriodController::class, 'edit'])->name('minggu');
        Route::post('/', [WeekPeriodController::class, 'update'])->name('minggu.update');
    });

    Route::middleware('role:admin')->prefix('pengaturan/target-run-rate')->name('run-rate-target.')->group(function () {
        Route::get('/', [RunRateTargetController::class, 'edit'])->name('edit');
        Route::post('/', [RunRateTargetController::class, 'update'])->name('update');
    });

    Route::middleware('role:admin')->prefix('pengaturan/tier-target')->name('tier-target.')->group(function () {
        Route::post('/{targetBulanan}', [TierTargetController::class, 'update'])->name('update');
    });

    Route::middleware('role:admin')->prefix('pengaturan/buyback')->name('buyback-setting.')->group(function () {
        Route::get('/', [BuybackSettingController::class, 'edit'])->name('edit');
        Route::post('/', [BuybackSettingController::class, 'update'])->name('update');
    });

    Route::middleware('role:admin')->prefix('pengaturan/google-calendar')->name('google-calendar.')->group(function () {
        Route::get('/', [\App\Http\Controllers\GoogleCalendarSettingController::class, 'edit'])->name('edit');
        Route::get('/connect', [\App\Http\Controllers\GoogleCalendarSettingController::class, 'connect'])->name('connect');
        Route::get('/callback', [\App\Http\Controllers\GoogleCalendarSettingController::class, 'callback'])->name('callback');
        Route::post('/disconnect', [\App\Http\Controllers\GoogleCalendarSettingController::class, 'disconnect'])->name('disconnect');
    });

    Route::middleware('role:admin')->prefix('pengaturan/backup')->name('backup.')->group(function () {
        Route::get('/', [BackupController::class, 'index'])->name('index');
        Route::post('/', [BackupController::class, 'run'])->name('run');
        Route::get('/{filename}/download', [BackupController::class, 'download'])->name('download');
    });

    Route::middleware('role:admin')->get('/data-health', [DataHealthController::class, 'index'])->name('data-health.index');

    Route::middleware('role:admin')->prefix('npd')->name('npd.')->group(function () {
        Route::get('/', [NpdProductController::class, 'index'])->name('index');
        Route::post('/{produk}/toggle', [NpdProductController::class, 'toggle'])->name('toggle');
    });

    Route::middleware('role:admin')->prefix('npd/trend-sku')->name('trend-sku.')->group(function () {
        Route::post('/{produk}', [\App\Http\Controllers\TrendSkuController::class, 'store'])->name('store');
        Route::put('/{trendSku}', [\App\Http\Controllers\TrendSkuController::class, 'update'])->name('update');
        Route::delete('/{trendSku}', [\App\Http\Controllers\TrendSkuController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('role:admin')->prefix('master-lms')->name('master-lms.')->group(function () {
        Route::get('/', [\App\Http\Controllers\MasterLmsController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\MasterLmsController::class, 'store'])->name('store');
        Route::put('/{lmsStep}', [\App\Http\Controllers\MasterLmsController::class, 'update'])->name('update');
        Route::delete('/{lmsStep}', [\App\Http\Controllers\MasterLmsController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('role:admin')->prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{targetUser}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('/{targetUser}', [UserController::class, 'update'])->name('update');
        Route::delete('/{targetUser}', [UserController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('role:admin')->prefix('import')->name('import.')->group(function () {
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::post('/', [ImportController::class, 'store'])->name('store');
        Route::post('/sync', [ImportController::class, 'sync'])->name('sync');
        Route::get('/template/{jenis}', [ImportController::class, 'downloadTemplate'])->name('template');
        Route::get('/target-bulanan/preview/{token}', [ImportController::class, 'previewTargetBulanan'])->name('target-bulanan.preview');
        Route::delete('/{importBatch}', [ImportController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('mitra')->name('mitra.')->group(function () {
        Route::get('/', [MitraController::class, 'index'])->name('index');
        Route::get('/export', [MitraController::class, 'export'])->name('export');

        Route::middleware('role:admin')->group(function () {
            Route::get('/create', [MitraController::class, 'create'])->name('create');
            Route::post('/', [MitraController::class, 'store'])->name('store');
            Route::get('/master-upload', [MitraController::class, 'showMasterUpload'])->name('master-upload');
            Route::post('/master-upload', [MitraController::class, 'masterUpload'])->name('master-upload.store');
            Route::get('/{mitra}/edit', [MitraController::class, 'edit'])->name('edit');
            Route::put('/{mitra}', [MitraController::class, 'update'])->name('update');
            Route::delete('/{mitra}', [MitraController::class, 'destroy'])->name('destroy');
            Route::post('/merge', [MitraController::class, 'merge'])->name('merge');
        });

        Route::get('/{mitra}', [MitraController::class, 'show'])->name('show');
    });

    Route::prefix('order')->name('order.')->group(function () {
        Route::get('/', [OrderController::class, 'index'])->name('index');
        Route::get('/export', [OrderController::class, 'export'])->name('export');
        Route::get('/{order}', [OrderController::class, 'show'])->name('show');

        Route::middleware('role:admin')->group(function () {
            Route::get('/{order}/edit', [OrderController::class, 'edit'])->name('edit');
            Route::put('/{order}', [OrderController::class, 'update'])->name('update');
        });
    });

    Route::prefix('followup')->name('followup.')->group(function () {
        Route::get('/', [FollowupLogController::class, 'index'])->name('index');
        Route::get('/export', [FollowupLogController::class, 'export'])->name('export');
        Route::get('/create', [FollowupLogController::class, 'create'])->name('create');
        Route::post('/', [FollowupLogController::class, 'store'])->name('store');
        Route::get('/{followupLog}/edit', [FollowupLogController::class, 'edit'])->name('edit');
        Route::put('/{followupLog}', [FollowupLogController::class, 'update'])->name('update');
        Route::delete('/{followupLog}', [FollowupLogController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('special-deal')->name('special-deal.')->group(function () {
        Route::get('/', [SpecialDealController::class, 'index'])->name('index');
        Route::get('/export/{segmen}', [SpecialDealController::class, 'export'])->name('export');
        Route::get('/create', [SpecialDealController::class, 'create'])->name('create');
        Route::post('/', [SpecialDealController::class, 'store'])->name('store');
        Route::middleware('role:admin')->group(function () {
            Route::get('/template', [SpecialDealController::class, 'template'])->name('template');
            Route::get('/upload', [SpecialDealController::class, 'showUpload'])->name('upload.show');
            Route::post('/upload', [SpecialDealController::class, 'upload'])->name('upload');
        });
        Route::get('/{specialDeal}/edit', [SpecialDealController::class, 'edit'])->name('edit');
        Route::put('/{specialDeal}', [SpecialDealController::class, 'update'])->name('update');
        Route::delete('/{specialDeal}', [SpecialDealController::class, 'destroy'])->middleware('role:admin')->name('destroy');
        Route::get('/{specialDeal}/mou', [SpecialDealController::class, 'mou'])->name('mou');
    });

    Route::prefix('tracking-cp')->name('tracking-cp.')->group(function () {
        Route::get('/', [CpCaseController::class, 'index'])->name('index');
        Route::get('/export', [CpCaseController::class, 'export'])->name('export');
        Route::get('/create', [CpCaseController::class, 'create'])->name('create');
        Route::get('/check-link-etalase', [CpCaseController::class, 'checkLinkEtalase'])->name('check-link-etalase');
        Route::post('/', [CpCaseController::class, 'store'])->name('store');
        Route::get('/{cpCase}/edit', [CpCaseController::class, 'edit'])->name('edit');
        Route::put('/{cpCase}', [CpCaseController::class, 'update'])->name('update');
        Route::delete('/{cpCase}', [CpCaseController::class, 'destroy'])->name('destroy');
        Route::patch('/{cpCase}/follow-up/{round}', [CpCaseController::class, 'updateFollowUp'])->where('round', '1|2|3')->name('follow-up.update');
        Route::patch('/{cpCase}/case-close', [CpCaseController::class, 'updateCaseClose'])->name('case-close.update');
        Route::patch('/{cpCase}/status-kasus/progres', [CpCaseController::class, 'markProgres'])->name('status-kasus.progres');
        Route::patch('/{cpCase}/takedown', [CpCaseController::class, 'updateTakedown'])->name('takedown.update');
        Route::patch('/{cpCase}/takedown/decision', [CpCaseController::class, 'decideTakedown'])->name('takedown.decision');
        Route::patch('/{cpCase}/takedown/listed', [CpCaseController::class, 'markListedToShopee'])->name('takedown.listed');
        Route::patch('/{cpCase}/takedown/selesai', [CpCaseController::class, 'decideShopeeListing'])->name('takedown.selesai');
    });

    Route::prefix('take-down-banding')->name('takedown-banding.')->group(function () {
        Route::get('/', [TakedownBandingController::class, 'index'])->name('index');
        Route::patch('/{cpTakedownBanding}', [TakedownBandingController::class, 'update'])->name('update');
    });

    Route::prefix('price-adjustment')->name('price-adjustment.')->group(function () {
        Route::get('/', [PriceAdjustmentRequestController::class, 'index'])->name('index');
        Route::get('/create', [PriceAdjustmentRequestController::class, 'create'])->name('create');
        Route::post('/', [PriceAdjustmentRequestController::class, 'store'])->name('store');
        Route::get('/{priceAdjustmentRequest}/edit', [PriceAdjustmentRequestController::class, 'edit'])->name('edit');
        Route::put('/{priceAdjustmentRequest}', [PriceAdjustmentRequestController::class, 'update'])->name('update');
        Route::delete('/{priceAdjustmentRequest}', [PriceAdjustmentRequestController::class, 'destroy'])->name('destroy');
        Route::patch('/{priceAdjustmentRequest}/decision', [PriceAdjustmentRequestController::class, 'decide'])->name('decision');
    });

    Route::get('price-adjustment-monitoring', [PriceAdjustmentRequestController::class, 'monitoring'])->name('price-adjustment-monitoring.index');

    Route::get('kpi', [\App\Http\Controllers\KpiController::class, 'index'])->name('kpi.index');
    Route::get('kpi/export/{jabatan}', [\App\Http\Controllers\KpiController::class, 'export'])->name('kpi.export');
    Route::middleware('role:admin')->group(function () {
        Route::get('kpi/pengaturan', [\App\Http\Controllers\KpiController::class, 'pengaturan'])->name('kpi.pengaturan');
        Route::post('kpi/pengaturan', [\App\Http\Controllers\KpiController::class, 'simpanPengaturan'])->name('kpi.pengaturan.simpan');
        Route::post('kpi/pengaturan/omset-historis', [\App\Http\Controllers\KpiController::class, 'simpanOmsetHistoris'])->name('kpi.pengaturan.omset-historis');
    });
    Route::get('kpi-partnership-compliance', [KpiPartnershipComplianceController::class, 'index'])->name('kpi-partnership-compliance.index');
    Route::get('kpi-partnership-compliance/export', [KpiPartnershipComplianceController::class, 'export'])->name('kpi-partnership-compliance.export');

    Route::prefix('growth-specialist')->name('growth-specialist.')->group(function () {
        Route::get('profiling-mitra', [\App\Http\Controllers\GrowthSpecialistController::class, 'index'])->name('profiling-mitra');
        Route::get('profiling-mitra/pilih-mitra', [\App\Http\Controllers\GrowthSpecialistController::class, 'create'])->name('profiling-mitra.create');
        Route::get('profiling-mitra/export', [\App\Http\Controllers\GrowthSpecialistController::class, 'export'])->name('profiling-mitra.export');
        Route::get('profiling-mitra/{mitra}', [\App\Http\Controllers\GrowthSpecialistController::class, 'edit'])->name('profiling-mitra.edit');
        Route::put('profiling-mitra/{mitra}', [\App\Http\Controllers\GrowthSpecialistController::class, 'update'])->name('profiling-mitra.update');
        Route::get('profiling-mitra/{mitra}/kartu', [\App\Http\Controllers\GrowthSpecialistController::class, 'kartu'])->name('profiling-mitra.kartu');
        Route::get('profiling-mitra/{mitra}/kartu-member', [\App\Http\Controllers\GrowthSpecialistController::class, 'kartuMember'])->name('profiling-mitra.kartu-member');
        Route::get('profiling-mitra/{mitra}/kartu-member/pdf', [\App\Http\Controllers\GrowthSpecialistController::class, 'kartuMemberPdf'])->name('profiling-mitra.kartu-member.pdf');
        Route::get('kartu-profil-mitra', [\App\Http\Controllers\GrowthSpecialistController::class, 'kartuPicker'])->name('kartu-profil-mitra');

        Route::get('set-up-lms', [\App\Http\Controllers\SetUpLmsController::class, 'index'])->name('set-up-lms');
        Route::get('set-up-lms/export', [\App\Http\Controllers\SetUpLmsController::class, 'export'])->name('set-up-lms.export');
        Route::post('set-up-lms/enroll', [\App\Http\Controllers\SetUpLmsController::class, 'enroll'])->name('set-up-lms.enroll');
        Route::delete('set-up-lms/enroll', [\App\Http\Controllers\SetUpLmsController::class, 'destroyEnrollment'])->name('set-up-lms.enroll.destroy');
        Route::post('set-up-lms/step', [\App\Http\Controllers\SetUpLmsController::class, 'storeStep'])->name('set-up-lms.step.store');
        Route::delete('set-up-lms/step', [\App\Http\Controllers\SetUpLmsController::class, 'destroyStep'])->name('set-up-lms.step.destroy');

        Route::get('set-up-lms/issue', [\App\Http\Controllers\SetUpLmsIssueController::class, 'index'])->name('set-up-lms.issue');
        Route::post('set-up-lms/issue', [\App\Http\Controllers\SetUpLmsIssueController::class, 'store'])->name('set-up-lms.issue.store');
        Route::delete('set-up-lms/issue/{setUpLmsIssue}', [\App\Http\Controllers\SetUpLmsIssueController::class, 'destroy'])->name('set-up-lms.issue.destroy');

        Route::get('komit-tracker', [\App\Http\Controllers\KomitTrackerController::class, 'index'])->name('komit-tracker');
        Route::get('komit-tracker/download', [\App\Http\Controllers\KomitTrackerController::class, 'download'])->name('komit-tracker.download');

        Route::get('tracking-performance', [\App\Http\Controllers\TrackingPerformanceController::class, 'index'])->name('tracking-performance');
        Route::get('tracking-performance/template', [\App\Http\Controllers\TrackingPerformanceController::class, 'template'])->name('tracking-performance.template');
        Route::get('tracking-performance/export', [\App\Http\Controllers\TrackingPerformanceController::class, 'export'])->name('tracking-performance.export');
        Route::post('tracking-performance/upload', [\App\Http\Controllers\TrackingPerformanceController::class, 'upload'])->name('tracking-performance.upload');
        Route::delete('tracking-performance/{trackingPerformance}', [\App\Http\Controllers\TrackingPerformanceController::class, 'destroy'])->name('tracking-performance.destroy');

        Route::get('tracking-performance/stand-in-line', [\App\Http\Controllers\StandInLineController::class, 'index'])->name('tracking-performance.stand-in-line');
        Route::get('tracking-performance/stand-in-line/download', [\App\Http\Controllers\StandInLineController::class, 'download'])->name('tracking-performance.stand-in-line.download');
        Route::post('tracking-performance/stand-in-line/note', [\App\Http\Controllers\StandInLineController::class, 'storeNote'])->name('tracking-performance.stand-in-line.note.store');
        Route::delete('tracking-performance/stand-in-line/note/{standInLineNote}', [\App\Http\Controllers\StandInLineController::class, 'destroyNote'])->name('tracking-performance.stand-in-line.note.destroy');

        Route::post('set-up-lms/note', [\App\Http\Controllers\SetUpLmsController::class, 'storeNote'])->name('set-up-lms.note.store');

        Route::prefix('followup')->name('followup.')->group(function () {
            Route::get('/', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'index'])->name('index');
            Route::get('/export', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'export'])->name('export');
            Route::post('/', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'store'])->name('store');
            Route::post('/red-zone', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'storeRedZone'])->name('red-zone.store');
            Route::post('/reset', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'storeReset'])->name('reset.store');
            Route::post('/pulihkan', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'storePulihkan'])->name('pulihkan.store');
            Route::get('/{followupLog}/edit', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'edit'])->name('edit');
            Route::put('/{followupLog}', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'update'])->name('update');
            Route::delete('/{followupLog}', [\App\Http\Controllers\DevelopmentFollowupLogController::class, 'destroy'])->name('destroy');
        });

        Route::get('red-zone', [\App\Http\Controllers\RedZoneController::class, 'index'])->name('red-zone');
    });

    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::post('/{kategori}/dismiss', [\App\Http\Controllers\NotificationController::class, 'dismiss'])->name('dismiss');
        Route::post('/dismiss-all', [\App\Http\Controllers\NotificationController::class, 'dismissAll'])->name('dismiss-all');
    });

    // Placeholder "Coming Soon" buat sisa menu Development — ganti satu-satu
    // dengan route/controller khusus begitu fiturnya beneran dibangun
    // (taruh route spesifiknya SEBELUM baris {page} ini biar gak ketiban
    // wildcard-nya).
    Route::get('development/{page}', [DevelopmentModuleController::class, 'show'])->name('development.show');
});
