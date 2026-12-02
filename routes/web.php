<?php

// Tempel baris-baris ini ke routes/web.php milik proyek.

use App\Http\Controllers\FlashSaleController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FlashSaleController::class, 'index'])->name('home');
Route::get('/flashsale', [FlashSaleController::class, 'index'])->name('flashsale');

Route::post('/flashsale/tanpa-lock', [FlashSaleController::class, 'lamarTanpaLock'])->name('lamar.tanpa_lock');
Route::post('/flashsale/pakai-lock', [FlashSaleController::class, 'lamarPakaiLock'])->name('lamar.pakai_lock');

// Tambahan: tombol reset di mode monitor
Route::post('/flashsale/reset', [FlashSaleController::class, 'reset'])->name('flashsale.reset');
