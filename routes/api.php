<?php

use App\Http\Controllers\Api\PowerBiController;
use App\Http\Middleware\PowerBiApiKey;
use Illuminate\Support\Facades\Route;

/*
| Endpoint read-only untuk Power BI. Prefix "/api" otomatis dari
| bootstrap/app.php. Throttle dipasang SEBELUM cek kunci supaya
| tebak-tebakan kunci juga ikut dibatasi.
*/
Route::prefix('powerbi')
    ->middleware(['throttle:60,1', PowerBiApiKey::class])
    ->controller(PowerBiController::class)
    ->group(function () {
        Route::get('omset-harian', 'omsetHarian');
        Route::get('penjualan-produk', 'penjualanProduk');
        Route::get('target-mitra', 'targetMitra');
        Route::get('target-kae', 'targetKae');
        Route::get('omset-bulanan-info', 'omsetBulananInfo');
        Route::get('mitra', 'mitra');
        Route::get('produk', 'produk');
        Route::get('kae', 'kae');
        Route::get('reaktivasi-kae', 'reaktivasiKae');
    });
