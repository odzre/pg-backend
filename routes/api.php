<?php

use App\Http\Controllers\Api\V1\ApiKeyController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BalanceController;
use App\Http\Controllers\Api\V1\SettlementController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Controllers\Api\V2\ProfileController as V2ProfileController;
use App\Http\Controllers\Api\V2\TransactionController as V2TransactionController;
use App\Http\Controllers\Api\V2\WebhookController as V2WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function () {

    /*
    |------------------------------------------------------------------
    | Jalur khusus frontend resmi (Next.js) — diamankan lewat network
    | isolation: hanya bisa diakses dari dalam VPS (nginx pg-internal
    | di 127.0.0.1:8081; akses publik ke /api/v1 diblokir nginx).
    |------------------------------------------------------------------
    */

    // Auth (public bagi frontend).
    Route::post('auth/register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');

    // Session + API key management (Sanctum bearer token).
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');

        Route::get('api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
        Route::post('api-keys', [ApiKeyController::class, 'store'])->name('api-keys.store');
        Route::delete('api-keys/{id}', [ApiKeyController::class, 'destroy'])->name('api-keys.destroy');
    });

    // Data endpoints (X-API-KEY or Sanctum bearer token).
    Route::middleware('auth.api')->group(function () {
        Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::post('transaction/create', [TransactionController::class, 'create'])->name('transaction.create');
        Route::get('transaction/{reference}', [TransactionController::class, 'show'])->name('transaction.show');
        Route::get('balance', [BalanceController::class, 'show'])->name('balance');
        Route::get('balance/mutations', [BalanceController::class, 'mutations'])->name('balance.mutations');
        Route::get('settlement/history', [SettlementController::class, 'index'])->name('settlement.history');
    });

    // Callback endpoints (authenticated via signature, not X-API-KEY).
    Route::post('webhook/qris/callback', [WebhookController::class, 'qris'])->name('webhook.qris');
    Route::post('webhook/va/callback', [WebhookController::class, 'va'])->name('webhook.va');
    Route::post('webhook/emoney/callback', [WebhookController::class, 'emoney'])->name('webhook.emoney');
});

/*
|--------------------------------------------------------------------------
| API v2 — REST API khusus user
|--------------------------------------------------------------------------
|
| Endpoint publik untuk user/merchant: profil, buat transaksi, cek status,
| dan webhook tunggal yang mendukung qris, va, dan emoney.
|
*/

Route::prefix('v2')->name('v2.')->group(function () {

    // User endpoints (X-API-KEY or Sanctum bearer token).
    Route::middleware('auth.api')->group(function () {
        Route::get('profile', [V2ProfileController::class, 'show'])->name('profile');
        Route::post('create-transaksi', [V2TransactionController::class, 'create'])->name('create-transaksi');
        Route::get('cek-status', [V2TransactionController::class, 'status'])->name('cek-status');
    });

    // Webhook tunggal untuk semua channel (divalidasi via signature).
    Route::post('webhook', [V2WebhookController::class, 'handle'])->name('webhook');
});
