<?php

use App\Dominios\Reclamos\Infraestructura\Http\Controllers\Web\ReclamosController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Reclamos: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

// Reclamos (ADR 0033 y 0039): la cola, la ficha con la conversación, la
// mediación de soporte y la resolución con resultado, reembolso y motivo.
Route::get('/panel/reclamos', [ReclamosController::class, 'index'])
    ->name('panel.reclamos.index');

Route::get('/panel/reclamos/{reclamo}', [ReclamosController::class, 'show'])
    ->whereNumber('reclamo')
    ->name('panel.reclamos.show');

Route::post('/panel/reclamos/{reclamo}/tomar', [ReclamosController::class, 'tomar'])
    ->whereNumber('reclamo')
    ->name('panel.reclamos.tomar');

Route::post('/panel/reclamos/{reclamo}/mensajes', [ReclamosController::class, 'mensaje'])
    ->whereNumber('reclamo')
    ->name('panel.reclamos.mensaje');

Route::post('/panel/reclamos/{reclamo}/resolver', [ReclamosController::class, 'resolver'])
    ->whereNumber('reclamo')
    ->name('panel.reclamos.resolver');
