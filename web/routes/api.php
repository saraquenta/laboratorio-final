<?php

use App\Http\Controllers\Api\AgenteApiController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CasetaApiController;
use App\Http\Controllers\Api\PasoApiController;
use App\Http\Controllers\Api\PlacaApiController;
use Illuminate\Support\Facades\Route;

/*
| API REST v1 (prefijo /api/v1). Todo protegido con Sanctum (Bearer) excepto /auth/google.
*/
Route::prefix('v1')->group(function () {
    Route::post('auth/google', [AuthController::class, 'google'])->middleware('throttle:20,1');

    Route::middleware(['auth:sanctum', 'activo'])->group(function () {
        Route::get('yo', [AuthController::class, 'yo']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('casetas', [CasetaApiController::class, 'index']);
        Route::get('casetas/{caseta}/resumen', [CasetaApiController::class, 'resumen']);

        Route::post('pasos/frame', [PasoApiController::class, 'frame'])->middleware('throttle:400,1');

        Route::post('placas/consultar', [PlacaApiController::class, 'consultar']);
        Route::post('placas/consultar-imagen', [PlacaApiController::class, 'consultarImagen']);
        Route::get('placas/{placa}/historial', [PlacaApiController::class, 'historial']);

        Route::post('agente/chat', [AgenteApiController::class, 'chat'])->middleware('throttle:60,1');
    });
});
