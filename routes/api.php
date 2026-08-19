<?php

use App\Http\Controllers\Api\V1\ApiKeyController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BalanceController;
use App\Http\Controllers\Api\V1\SettlementController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\WebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function () {

    // Auth (public).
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
