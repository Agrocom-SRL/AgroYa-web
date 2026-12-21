<?php

use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\AprobacionController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\DocumentosController as DocumentosPanelController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\OperadoresController as OperadoresPanelController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\ProveedoresController;
use App\Dominios\Proveedores\Infraestructura\Http\Controllers\Web\RedireccionDeProveedorAOperador;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Proveedores: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

// Marketplace (ADR 0028, 0029, 0032): cola de aprobación de proveedores,
// operadores, drones y documentos. Los permisos son de grano
// fino por entidad y por acción (`proveedores.proveedor.ver`/`.aprobar`/
// `.suspender`/`.dar_baja`, y sus pares de operador y
// `flota.dron.*`), verificados DENTRO de cada controlador contra el ROL
// ACTIVO. La ficha de cada uno ofrece las acciones que el rol puede hacer.
//
// F5 de la reorganización del panel (ADR 0096): el ítem "Proveedores" ya no existe como concepto
// visible — su listado y su ficha se absorben en los de Operadores — así que las dos rutas `GET`
// responden 301 (invariante de convenciones, §3.2 de docs/diseno/reorganizacion-panel.md). El
// nombre de ruta se conserva para que las referencias existentes (bitácora, avisos guardados,
// enlaces de otros módulos) sigan resolviendo.
Route::redirect('/panel/cuentas/proveedores', '/panel/cuentas/operadores', 301)
    ->name('panel.cuentas.proveedores.index');

// Alta a mano de proveedores, operadores y drones (pendientes de aprobación, como el registro de la app).
Route::get('/panel/cuentas/proveedores/crear', [ProveedoresController::class, 'create'])
    ->name('panel.cuentas.proveedores.create');

Route::post('/panel/cuentas/proveedores', [ProveedoresController::class, 'store'])
    ->name('panel.cuentas.proveedores.store');

// F5: la ficha de un proveedor redirige a la del operador titular (o encargado de la empresa).
Route::get('/panel/cuentas/proveedores/{proveedor}', RedireccionDeProveedorAOperador::class)
    ->whereNumber('proveedor')
    ->name('panel.cuentas.proveedores.show');

Route::post('/panel/cuentas/proveedores/{proveedor}/celular', [ProveedoresController::class, 'cambiarCelular'])
    ->whereNumber('proveedor')
    ->name('panel.cuentas.proveedores.celular');

// La oficina carga o corrige el correo con el que entra a su app: el acceso es solo con el código por correo (ADR 0089).
Route::post('/panel/cuentas/proveedores/{proveedor}/correo', [ProveedoresController::class, 'cambiarCorreo'])
    ->whereNumber('proveedor')
    ->name('panel.cuentas.proveedores.correo');

Route::post('/panel/cuentas/proveedores/{id}/espera', [AprobacionController::class, 'esperaProveedor'])
    ->whereNumber('id')
    ->name('panel.cuentas.proveedores.espera');

Route::post('/panel/cuentas/proveedores/{id}/resolver', [AprobacionController::class, 'proveedor'])
    ->whereNumber('id')
    ->name('panel.cuentas.proveedores.resolver');

Route::get('/panel/cuentas/operadores', [OperadoresPanelController::class, 'index'])
    ->name('panel.cuentas.operadores.index');

Route::get('/panel/cuentas/operadores/crear', [OperadoresPanelController::class, 'create'])
    ->name('panel.cuentas.operadores.create');

Route::post('/panel/cuentas/operadores', [OperadoresPanelController::class, 'store'])
    ->name('panel.cuentas.operadores.store');

Route::get('/panel/cuentas/operadores/{operador}', [OperadoresPanelController::class, 'show'])
    ->whereNumber('operador')
    ->name('panel.cuentas.operadores.show');

Route::post('/panel/cuentas/operadores/{operador}/celular', [OperadoresPanelController::class, 'cambiarCelular'])
    ->whereNumber('operador')
    ->name('panel.cuentas.operadores.celular');

// La oficina carga o corrige el correo con el que entra a su app: el acceso es solo con el código por correo (ADR 0089).
Route::post('/panel/cuentas/operadores/{operador}/correo', [OperadoresPanelController::class, 'cambiarCorreo'])
    ->whereNumber('operador')
    ->name('panel.cuentas.operadores.correo');

// F6 (ADR 0096): cierre auditado de sesiones del usuario desde la ficha (mismo patrón que Clientes, #648).
Route::post('/panel/cuentas/operadores/{usuarioId}/cerrar-sesion/{tokenId}', [OperadoresPanelController::class, 'cerrarSesion'])
    ->whereNumber('usuarioId')
    ->whereNumber('tokenId')
    ->name('panel.cuentas.operadores.cerrar-sesion');

Route::post('/panel/cuentas/operadores/{id}/espera', [AprobacionController::class, 'esperaOperador'])
    ->whereNumber('id')
    ->name('panel.cuentas.operadores.espera');

Route::post('/panel/cuentas/operadores/{id}/resolver', [AprobacionController::class, 'operador'])
    ->whereNumber('id')
    ->name('panel.cuentas.operadores.resolver');

Route::get('/panel/verificacion/documentos', [DocumentosPanelController::class, 'index'])
    ->name('panel.verificacion.documentos.index');

Route::get('/panel/verificacion/documentos/{documento}/archivo', [DocumentosPanelController::class, 'archivo'])
    ->whereNumber('documento')
    ->name('panel.verificacion.documentos.archivo');

Route::get('/panel/verificacion/documentos/{documento}/descargar', [DocumentosPanelController::class, 'descargar'])
    ->whereNumber('documento')
    ->middleware('throttle:30,1')
    ->name('panel.verificacion.documentos.descargar');

Route::delete('/panel/verificacion/documentos/{documento}', [DocumentosPanelController::class, 'destroy'])
    ->whereNumber('documento')
    ->name('panel.verificacion.documentos.destroy');

Route::post('/panel/verificacion/documentos/subir', [DocumentosPanelController::class, 'subir'])
    ->middleware('throttle:120,1')
    ->name('panel.verificacion.documentos.subir');

Route::post('/panel/verificacion/documentos/{documento}/revisar', [DocumentosPanelController::class, 'revisar'])
    ->whereNumber('documento')
    ->name('panel.verificacion.documentos.revisar');
