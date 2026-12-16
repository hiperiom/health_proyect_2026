<?php

use App\Http\Controllers\Api\V1\ScannerController;
use App\Http\Controllers\Ocr\OcrController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas API del Escáner OCR y Escáner Clínico Híbrido
|--------------------------------------------------------------------------
|
| Se protegen con los middlewares de sesión y verificación de Laravel para
| permitir peticiones autenticadas desde Vue/Axios con protección CSRF.
|
*/
Route::middleware(['web', 'auth', 'verified'])->group(function (): void {
    Route::post('/ocr/escanear', [OcrController::class, 'escanear'])
        ->name('api.ocr.escanear');

    Route::post('/v1/scanner/resolve', [ScannerController::class, 'resolve'])
        ->name('api.v1.scanner.resolve');
});
