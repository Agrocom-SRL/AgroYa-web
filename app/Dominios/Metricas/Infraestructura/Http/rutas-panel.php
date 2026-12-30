<?php

use App\Dominios\Metricas\Infraestructura\Http\Controllers\Web\MetricasController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Metricas: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

// Métricas del mercado (especificación §14): solicitudes, asignación, aceptación,
// calificación, reclamos, tiempos e ingreso. Solo lectura.
Route::get('/panel/metricas', [MetricasController::class, 'index'])
    ->name('panel.metricas.index');

// El equipo Agrocom frente a los independientes (ADR 0119), por operador y por periodo. Solo lectura, mismo permiso.
Route::get('/panel/metricas/equipo', [MetricasController::class, 'equipo'])
    ->name('panel.metricas.equipo');
