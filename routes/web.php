<?php

use App\Http\Controllers\FlashSaleController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FlashSaleController::class, 'landing'])->name('home');
Route::get('/flashsale', [FlashSaleController::class, 'index'])->name('flashsale');

Route::post('/flashsale/pakai-lock', [FlashSaleController::class, 'lamarPakaiLock'])->name('lamar.pakai_lock');
Route::post('/flashsale/occ', [FlashSaleController::class, 'lamarPakaiOcc'])->name('lamar.occ');

Route::post('/flashsale/reset', [FlashSaleController::class, 'reset'])->name('flashsale.reset');