<?php

use App\Http\Controllers\Ocr\OcrController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas API del Escáner OCR
|--------------------------------------------------------------------------
|
| Se protegen con los middlewares de sesión y verificación de Laravel para
| permitir peticiones autenticadas desde Vue/Axios con protección CSRF.
|
*/
Route::middleware(['web', 'auth', 'verified'])->group(function (): void {
    Route::post('/ocr/escanear', [OcrController::class, 'escanear'])
        ->name('api.ocr.escanear');
});
