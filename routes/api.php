<?php

use App\Http\Controllers\Api\V1\AttendanceClockController;
use App\Http\Controllers\Api\V1\AttendanceEnrollmentController;
use App\Http\Controllers\Api\V1\AttendanceTotemController;
use App\Http\Controllers\Api\V1\ScannerController;
use App\Http\Controllers\Ocr\OcrController;
use App\Http\Middleware\EnsureRoleSelection;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas API de Escáneres y Control Criptográfico de Asistencia (PWA)
|--------------------------------------------------------------------------
|
| Se protegen con los middlewares de sesión y verificación de Laravel para
| permitir peticiones autenticadas desde Vue/Axios con protección CSRF.
|
*/
Route::middleware(['web', 'auth', 'verified', EnsureRoleSelection::class])->group(function (): void {
    Route::post('/ocr/escanear', [OcrController::class, 'escanear'])
        ->middleware('throttle:ocr')
        ->name('api.ocr.escanear');

    Route::post('/v1/scanner/resolve', [ScannerController::class, 'resolve'])
        ->middleware('throttle:scanner')
        ->name('api.v1.scanner.resolve');

    Route::prefix('v1/attendance')
        ->middleware('throttle:attendance')
        ->name('api.v1.attendance.')
        ->group(function (): void {
            Route::post('/enrollment-tokens', [AttendanceEnrollmentController::class, 'issueToken'])
                ->name('enrollment-tokens.store');
            Route::post('/devices/enroll', [AttendanceEnrollmentController::class, 'complete'])
                ->name('devices.enroll');
            Route::post('/devices/{device}/revoke', [AttendanceEnrollmentController::class, 'revokeDevice'])
                ->name('devices.revoke');

            Route::post('/totem/challenges', [AttendanceTotemController::class, 'issueChallenge'])
                ->name('totem.challenges.store');

            Route::get('/status', [AttendanceClockController::class, 'status'])
                ->name('status');
            Route::post('/clock', [AttendanceClockController::class, 'record'])
                ->middleware('throttle:attendance-clock')
                ->name('clock');
            Route::post('/logs/{log}/corrections', [AttendanceClockController::class, 'appendCorrection'])
                ->name('logs.corrections.store');
            Route::patch('/alerts/{alert}', [AttendanceClockController::class, 'reviewAlert'])
                ->name('alerts.update');
        });
});
