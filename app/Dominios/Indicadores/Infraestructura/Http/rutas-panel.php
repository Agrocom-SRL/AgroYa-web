<?php

use App\Dominios\Indicadores\Infraestructura\Http\Controllers\Web\CuentasPorRevisarController;
use Illuminate\Support\Facades\Route;

Route::get('/panel/calificaciones/usuarios', [CuentasPorRevisarController::class, 'index'])
    ->name('panel.calificaciones.usuarios');

Route::get('/panel/calificaciones/usuarios/{usuario}', [CuentasPorRevisarController::class, 'show'])
    ->whereNumber('usuario')
    ->name('panel.calificaciones.usuarios.show');
