<?php

use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Web\AvisosController;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Web\NotificacionesController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Notificaciones: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

// Campana del header (tarea 141, ADR 0025): los avisos del motor de
// notificaciones. SIN permiso propio, mismo criterio que el perfil: el
// sujeto es siempre la cuenta autenticada, nunca un id de la petición
// — `abrir` busca el aviso ENTRE LOS DE ESA CUENTA (404 si es de otra)
// y resuelve el destino contra el rol activo.
Route::get('/panel/notificaciones', [NotificacionesController::class, 'index'])
    ->name('panel.notificaciones.index');

Route::get('/panel/notificaciones/{notificacion}/abrir', [NotificacionesController::class, 'abrir'])
    // Hasta 18 dígitos: un id más largo no cabe en un bigint ni en el `int` del controlador y daría 500.
    ->where('notificacion', '[0-9]{1,18}')
    ->name('panel.notificaciones.abrir');

Route::post('/panel/notificaciones/marcar-todas', [NotificacionesController::class, 'marcarTodas'])
    ->name('panel.notificaciones.marcar-todas');

Route::post('/panel/notificaciones/limpiar', [NotificacionesController::class, 'limpiar'])
    ->name('panel.notificaciones.limpiar');

// Avisos que el sistema envió a clientes, proveedores y administradores
// (`notificaciones.aviso.ver`). Solo lectura.
Route::get('/panel/avisos', [AvisosController::class, 'index'])
    ->name('panel.avisos.index');
