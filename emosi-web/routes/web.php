<?php

use App\Http\Controllers\EmotionController;
use Illuminate\Support\Facades\Route;

// Halaman
Route::get('/', [EmotionController::class, 'index'])->name('emotion.index');
Route::get('/emotion', [EmotionController::class, 'index'])->name('emotion.realtime');
Route::get('/emotion/upload', [EmotionController::class, 'upload'])->name('emotion.upload');

// API (dipanggil via AJAX dari frontend)
Route::post('/emotion/predict', [EmotionController::class, 'predict'])->name('emotion.predict');
Route::post('/emotion/upload-predict', [EmotionController::class, 'uploadPredict'])->name('emotion.upload-predict');
Route::get('/emotion/health', [EmotionController::class, 'health'])->name('emotion.health');
