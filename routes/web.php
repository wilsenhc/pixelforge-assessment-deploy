<?php

use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\GenerateController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\GenerationQuoteController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::post('webhooks/pixelforge', PixelforgeWebhookController::class)
    ->name('webhooks.pixelforge');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('dashboard', '/generations')->name('dashboard');

    Route::get('generate', [GenerateController::class, 'index'])->name('generate');

    Route::get('generations', [HistoryController::class, 'index'])->name('generations.index');

    Route::post('generations/quote', [GenerationQuoteController::class, 'store'])
        ->name('generations.quote');

    Route::post('generations', [GenerationController::class, 'store'])
        ->name('generations.store');

    Route::post('generations/{generation}/retry', [GenerationController::class, 'retry'])
        ->name('generations.retry');

    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('billing/purchase', [BillingController::class, 'purchase'])->name('billing.purchase');

    Route::middleware('admin')->group(function () {
        Route::get('admin/report', [ReportController::class, 'index'])->name('admin.report');
    });
});

require __DIR__.'/settings.php';
