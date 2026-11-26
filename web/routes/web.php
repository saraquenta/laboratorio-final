<?php

use App\Http\Controllers\AlertaController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\CasetaController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\EvidenciaController;
use App\Http\Controllers\ModeloController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\PasoController;
use App\Http\Controllers\TarifaController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VehiculoController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'panel' : 'login'));

// ---------------- Autenticación EXCLUSIVA con Google ----------------
Route::get('/login', [GoogleController::class, 'login'])->name('login');
Route::get('/auth/google', [GoogleController::class, 'redirigir'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
Route::get('/acceso-denegado', [GoogleController::class, 'accesoDenegado'])->name('acceso.denegado');
Route::post('/logout', [GoogleController::class, 'logout'])->name('logout');

Route::middleware(['auth', 'activo'])->group(function () {
    // Pestaña General + 4 pestañas de modelos
    Route::get('/panel', [PanelController::class, 'index'])->name('panel');
    Route::get('/panel/datos', [PanelController::class, 'datos'])->name('panel.datos');
    Route::post('/panel/procesar', [PanelController::class, 'procesar'])->name('panel.procesar');
    Route::get('/modelos/{modelo}', [ModeloController::class, 'show'])->whereIn('modelo', ['m1', 'm2', 'm3', 'm4'])->name('modelos.show');
    Route::post('/modelos/{modelo}/inferir', [ModeloController::class, 'inferir'])->whereIn('modelo', ['m1', 'm2', 'm3', 'm4'])->name('modelos.inferir');

    // Consulta (operador y administrador)
    Route::get('/vehiculos', [VehiculoController::class, 'index'])->name('vehiculos.index');
    Route::get('/tarifas', [TarifaController::class, 'index'])->name('tarifas.index');
    Route::get('/casetas', [CasetaController::class, 'index'])->name('casetas.index');
    Route::get('/pasos', [PasoController::class, 'index'])->name('pasos.index');
    Route::get('/pasos/{paso}', [PasoController::class, 'show'])->name('pasos.show');
    Route::get('/alertas', [AlertaController::class, 'index'])->name('alertas.index');
    Route::post('/alertas/{alerta}/atender', [AlertaController::class, 'atender'])->name('alertas.atender');
    Route::get('/chat', [ChatController::class, 'index'])->name('chat');
    Route::post('/chat/mensaje', [ChatController::class, 'mensaje'])->middleware('throttle:60,1')->name('chat.mensaje');
    Route::get('/estado', [EstadoController::class, 'index'])->name('estado');
    Route::get('/estado/health', [EstadoController::class, 'health'])->name('estado.health');
    Route::get('/evidencias/{evidencia}', [EvidenciaController::class, 'show'])->name('evidencias.show');

    // Administración (solo rol administrador)
    Route::middleware('rol:administrador')->group(function () {
        Route::resource('vehiculos', VehiculoController::class)->except(['index', 'show']);
        Route::resource('tarifas', TarifaController::class)->except(['index', 'show']);
        Route::resource('casetas', CasetaController::class)->except(['index', 'show']);
        Route::resource('usuarios', UsuarioController::class)->except(['show']);
        Route::post('/estado/configuracion', [EstadoController::class, 'guardar'])->name('estado.guardar');
        Route::get('/estado/exportar-bd/{formato}', [EstadoController::class, 'exportar'])->whereIn('formato', ['json', 'sql'])->name('estado.exportar');
    });
});
