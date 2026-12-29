<?php

use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\ClientesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\CultivosController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\InicioMapaController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\PropiedadesController;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\SolicitudesController as SolicitudesPanelController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Solicitudes: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

// Solicitudes de servicio (ADR 0027): el administrador las consulta y, con
// el permiso de cancelar, las cancela con motivo. El cliente las crea
// desde la app; el panel no crea ni edita solicitudes.
Route::get('/panel/solicitudes', [SolicitudesPanelController::class, 'index'])
    ->name('panel.solicitudes.index');

Route::get('/panel/solicitudes/{solicitud}', [SolicitudesPanelController::class, 'show'])
    ->whereNumber('solicitud')
    ->name('panel.solicitudes.show');

// El chat de las partes (ADR 0047, enmienda del 2026-12-09): solo con un reclamo o un ticket abierto
// sobre ese servicio; cada lectura queda en la bitácora.
Route::get('/panel/solicitudes/{solicitud}/chat', [SolicitudesPanelController::class, 'chat'])
    ->whereNumber('solicitud')
    ->name('panel.solicitudes.chat');

Route::post('/panel/solicitudes/{solicitud}/cancelar', [SolicitudesPanelController::class, 'cancelar'])
    ->whereNumber('solicitud')
    ->name('panel.solicitudes.cancelar');

// ADR 0104: el administrador finaliza un trabajo que el operador no marcó, y ve las fotos de su avance.
Route::post('/panel/solicitudes/{solicitud}/finalizar', [SolicitudesPanelController::class, 'finalizar'])
    ->whereNumber('solicitud')
    ->name('panel.solicitudes.finalizar');
Route::get('/panel/solicitudes/avances/{avance}/archivo', [SolicitudesPanelController::class, 'avance'])
    ->whereNumber('avance')
    ->middleware('sesion.solo-lectura')
    ->name('panel.solicitudes.avance');

// Inicio › Mapas (ADR 0080, reemplaza el mapa de la 0069): solicitudes y propiedades de todos los clientes.
// Mismo permiso del listado de solicitudes; el JSON es del panel, no de `/api`.
Route::get('/panel/inicio/mapa', [InicioMapaController::class, 'index'])
    ->name('panel.inicio.mapa.index');

Route::get('/panel/inicio/mapa/datos', [InicioMapaController::class, 'datos'])
    ->name('panel.inicio.mapa.datos');

Route::get('/panel/cuentas/clientes', [ClientesController::class, 'index'])
    ->name('panel.cuentas.clientes.index');

// Alta a mano para quien llega a la oficina (mismo caso de uso que el registro de la app).
Route::get('/panel/cuentas/clientes/crear', [ClientesController::class, 'create'])
    ->name('panel.cuentas.clientes.create');

Route::post('/panel/cuentas/clientes', [ClientesController::class, 'store'])
    ->name('panel.cuentas.clientes.store');

Route::get('/panel/cuentas/clientes/{cliente}', [ClientesController::class, 'show'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.show');

Route::post('/panel/cuentas/clientes/{cliente}/aprobar', [ClientesController::class, 'aprobar'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.aprobar');

Route::post('/panel/cuentas/clientes/{cliente}/aprobar-todo', [ClientesController::class, 'aprobarTodo'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.aprobar-todo');

Route::post('/panel/cuentas/clientes/{cliente}/rechazar', [ClientesController::class, 'rechazar'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.rechazar');

Route::post('/panel/cuentas/clientes/{cliente}/suspender', [ClientesController::class, 'suspender'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.suspender');

Route::post('/panel/cuentas/clientes/{cliente}/espera', [ClientesController::class, 'espera'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.espera');

Route::post('/panel/cuentas/clientes/{cliente}/reactivar', [ClientesController::class, 'reactivar'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.reactivar');

// La oficina carga o corrige el celular con el que el cliente entra a su app (ADR 0086, enmienda del 2026-12-16).
Route::post('/panel/cuentas/clientes/{cliente}/celular', [ClientesController::class, 'cambiarCelular'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.celular');

// La oficina carga o corrige el correo con el que entra a su app: el acceso es solo con el código por correo (ADR 0089).
Route::post('/panel/cuentas/clientes/{cliente}/correo', [ClientesController::class, 'cambiarCorreo'])
    ->whereNumber('cliente')
    ->name('panel.cuentas.clientes.correo');

// F6 (ADR 0096): cierre auditado de sesiones del usuario desde la ficha.
Route::post('/panel/cuentas/clientes/{usuarioId}/cerrar-sesion/{tokenId}', [ClientesController::class, 'cerrarSesion'])
    ->whereNumber('usuarioId')
    ->whereNumber('tokenId')
    ->name('panel.cuentas.clientes.cerrar-sesion');

// Cuentas › Propiedades (ADR 0096, F7): los terrenos de los clientes, con sus fotos y sus
// solicitudes. Ficha de solo lectura; la propiedad se registra y se corrige desde la app,
// pero también se pueden registrar a mano desde el panel.
Route::get('/panel/cuentas/propiedades', [PropiedadesController::class, 'index'])
    ->name('panel.cuentas.propiedades.index');

// Alta a mano para quien llama por teléfono.
Route::get('/panel/cuentas/propiedades/crear', [PropiedadesController::class, 'create'])
    ->name('panel.cuentas.propiedades.create');

Route::post('/panel/cuentas/propiedades', [PropiedadesController::class, 'store'])
    ->name('panel.cuentas.propiedades.store');

Route::get('/panel/cuentas/propiedades/fotos/{foto}/archivo', [PropiedadesController::class, 'foto'])
    ->whereNumber('foto')
    ->middleware('sesion.solo-lectura')
    ->name('panel.cuentas.propiedades.foto');

Route::get('/panel/cuentas/propiedades/{terreno}', [PropiedadesController::class, 'show'])
    ->whereNumber('terreno')
    ->name('panel.cuentas.propiedades.show');

// Cultivos que la app del cliente sugiere al describir un terreno: el administrador los mantiene
// (`solicitudes.cultivo.ver` / `.gestionar`). Eliminar es borrado lógico.
Route::get('/panel/cultivos', [CultivosController::class, 'index'])
    ->name('panel.cultivos.index');

Route::get('/panel/cultivos/crear', [CultivosController::class, 'create'])
    ->name('panel.cultivos.create');

Route::post('/panel/cultivos', [CultivosController::class, 'store'])
    ->name('panel.cultivos.store');

Route::get('/panel/cultivos/{cultivo}/editar', [CultivosController::class, 'edit'])
    ->whereNumber('cultivo')
    ->name('panel.cultivos.edit');

Route::put('/panel/cultivos/{cultivo}', [CultivosController::class, 'update'])
    ->whereNumber('cultivo')
    ->name('panel.cultivos.update');

Route::post('/panel/cultivos/{cultivo}/activo', [CultivosController::class, 'alternarActivo'])
    ->whereNumber('cultivo')
    ->name('panel.cultivos.activo');

Route::delete('/panel/cultivos/{cultivo}', [CultivosController::class, 'destroy'])
    ->whereNumber('cultivo')
    ->name('panel.cultivos.destroy');
