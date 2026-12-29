<?php

use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Web\CalificacionesController;
use App\Dominios\Calificaciones\Infraestructura\Http\Controllers\Web\SancionesController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Calificaciones: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

// Calificaciones (ADR 0031 y 0039): la cola de moderación; ocultar con causa y
// motivo o dejar visible. Ocultar no borra: deja de contar para el promedio.

Route::get('/panel/calificaciones', [CalificacionesController::class, 'index'])
    ->name('panel.calificaciones.index');

Route::post('/panel/calificaciones/{calificacion}/ocultar', [CalificacionesController::class, 'ocultar'])
    ->whereNumber('calificacion')
    ->name('panel.calificaciones.ocultar');

Route::post('/panel/calificaciones/{calificacion}/restablecer', [CalificacionesController::class, 'restablecer'])
    ->whereNumber('calificacion')
    ->name('panel.calificaciones.restablecer');

// Penalizaciones por rescisión y restricciones de cuenta (ADR 0058).
Route::get('/panel/calificaciones/penalizaciones', [SancionesController::class, 'index'])
    ->name('panel.calificaciones.penalizaciones');

Route::get('/panel/sanciones', [SancionesController::class, 'anterior'])
    ->name('panel.sanciones.index');

Route::post('/panel/sanciones/penalizaciones/{penalizacion}', [SancionesController::class, 'resolverPenalizacion'])
    ->whereNumber('penalizacion')
    ->name('panel.sanciones.penalizaciones.resolver');

Route::post('/panel/sanciones/restricciones/{restriccion}', [SancionesController::class, 'resolverRestriccion'])
    ->whereNumber('restriccion')
    ->name('panel.sanciones.restricciones.resolver');
