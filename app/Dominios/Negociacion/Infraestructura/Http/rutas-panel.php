<?php

use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Web\IntervencionController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Web\PreferentesController;
use App\Dominios\Negociacion\Infraestructura\Http\Controllers\Web\ReportesDelChatController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Negociacion: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

Route::post('/panel/solicitudes/{solicitud}/proveedores/{proveedor}/cerrar-negociacion', [IntervencionController::class, 'cerrar'])
    ->whereNumber(['solicitud', 'proveedor'])
    ->name('panel.solicitudes.cerrar-negociacion');

// Reportes del chat (ADR 0047, puntos 15 a 17): la cola, la ficha con lo reportado, la foto y resolver.
Route::get('/panel/reportes-chat', [ReportesDelChatController::class, 'index'])
    ->name('panel.reportes-chat.index');

Route::get('/panel/reportes-chat/{reporte}', [ReportesDelChatController::class, 'show'])
    ->whereNumber('reporte')
    ->name('panel.reportes-chat.show');

Route::get('/panel/reportes-chat/{reporte}/fotos/{mensaje}', [ReportesDelChatController::class, 'foto'])
    ->whereNumber(['reporte', 'mensaje'])
    ->middleware('sesion.solo-lectura')
    ->name('panel.reportes-chat.foto');

Route::post('/panel/reportes-chat/{reporte}/resolver', [ReportesDelChatController::class, 'resolver'])
    ->whereNumber('reporte')
    ->name('panel.reportes-chat.resolver');

// Solicitudes preferentes (ADR 0120), dentro de Configuración y con permiso propio.
Route::get('/panel/configuracion/preferentes', [PreferentesController::class, 'index'])
    ->name('panel.preferentes.index');
Route::post('/panel/configuracion/preferentes', [PreferentesController::class, 'actualizar'])
    ->name('panel.preferentes.actualizar');
Route::post('/panel/configuracion/preferentes/efecto', [PreferentesController::class, 'efecto'])
    ->name('panel.preferentes.efecto');
