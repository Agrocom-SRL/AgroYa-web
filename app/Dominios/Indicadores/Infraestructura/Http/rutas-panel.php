<?php

use App\Dominios\Indicadores\Infraestructura\Http\Controllers\Web\AccionesDeCuentaController;
use App\Dominios\Indicadores\Infraestructura\Http\Controllers\Web\CuentasPorRevisarController;
use Illuminate\Support\Facades\Route;

Route::get('/panel/calificaciones/usuarios', [CuentasPorRevisarController::class, 'index'])
    ->name('panel.calificaciones.usuarios');

Route::get('/panel/calificaciones/usuarios/{usuario}', [CuentasPorRevisarController::class, 'show'])
    ->whereNumber('usuario')
    ->name('panel.calificaciones.usuarios.show');

Route::post('/panel/calificaciones/usuarios/{usuario}/suspender', [AccionesDeCuentaController::class, 'suspender'])
    ->whereNumber('usuario')
    ->name('panel.calificaciones.usuarios.suspender');

Route::post('/panel/calificaciones/usuarios/{usuario}/vetar', [AccionesDeCuentaController::class, 'vetar'])
    ->whereNumber('usuario')
    ->name('panel.calificaciones.usuarios.vetar');

Route::post('/panel/calificaciones/usuarios/{usuario}/quitar-veto', [AccionesDeCuentaController::class, 'quitarVeto'])
    ->whereNumber('usuario')
    ->name('panel.calificaciones.usuarios.quitar-veto');

Route::post('/panel/calificaciones/usuarios/{usuario}/renovar-veto', [AccionesDeCuentaController::class, 'renovarVeto'])
    ->whereNumber('usuario')
    ->name('panel.calificaciones.usuarios.renovar-veto');

Route::post('/panel/calificaciones/usuarios/{usuario}/eliminar', [AccionesDeCuentaController::class, 'eliminar'])
    ->whereNumber('usuario')
    ->name('panel.calificaciones.usuarios.eliminar');

Route::post('/panel/calificaciones/usuarios/{usuario}/escribir', [AccionesDeCuentaController::class, 'escribir'])
    ->whereNumber('usuario')
    ->name('panel.calificaciones.usuarios.escribir');
