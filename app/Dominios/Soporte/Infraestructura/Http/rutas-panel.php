<?php

use App\Dominios\Soporte\Infraestructura\Http\Controllers\Web\TicketsController as TicketsDeSoporteController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Soporte: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

// Tickets de soporte (ADR 0057): la bandeja, la ficha con el hilo y las capturas, atender,
// responder, cerrar y reabrir. Las capturas se sirven del disco privado, nunca por una URL pública.
Route::get('/panel/soporte', [TicketsDeSoporteController::class, 'index'])
    ->name('panel.soporte.index');

Route::get('/panel/soporte/adjuntos/{adjunto}/archivo', [TicketsDeSoporteController::class, 'archivo'])
    ->whereNumber('adjunto')
    ->middleware('sesion.solo-lectura')
    ->name('panel.soporte.archivo');

Route::get('/panel/soporte/{ticket}', [TicketsDeSoporteController::class, 'show'])
    ->whereNumber('ticket')
    ->name('panel.soporte.show');

Route::post('/panel/soporte/{ticket}/tomar', [TicketsDeSoporteController::class, 'tomar'])
    ->whereNumber('ticket')
    ->name('panel.soporte.tomar');

Route::post('/panel/soporte/{ticket}/mensajes', [TicketsDeSoporteController::class, 'mensaje'])
    ->whereNumber('ticket')
    ->name('panel.soporte.mensaje');

Route::post('/panel/soporte/{ticket}/cerrar', [TicketsDeSoporteController::class, 'cerrar'])
    ->whereNumber('ticket')
    ->name('panel.soporte.cerrar');

Route::post('/panel/soporte/{ticket}/reabrir', [TicketsDeSoporteController::class, 'reabrir'])
    ->whereNumber('ticket')
    ->name('panel.soporte.reabrir');
