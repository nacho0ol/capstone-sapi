<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PesananController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PiutangController;

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function () {
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Orderan
    Route::apiResource('pesanan', PesananController::class)->except(['update', 'destroy']);
    Route::put('pesanan/{id}/batal', [PesananController::class, 'cancel']);

    // Tagihan
    Route::get('piutang', [PiutangController::class, 'index']);
    Route::get('piutang/{id}', [PiutangController::class, 'show']);
    Route::put('piutang/{id}/bayar', [PiutangController::class, 'bayar']);

    // Laporan
    Route::get('laporan/laba-rugi', [LaporanController::class, 'labaRugi']);
});