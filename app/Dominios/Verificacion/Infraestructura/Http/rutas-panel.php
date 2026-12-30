<?php

use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Web\DocumentosController as DocumentosPanelController;
use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Web\FotosDeDronController;
use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Web\SolicitudesCambioDatosController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Verificación: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

// Solicitudes de cambio de datos personales (ADR 0088, segundo paso): la cola, la ficha con el antes y el después,
// aprobar (aplica los datos) y rechazar con motivo. Permisos `seguridad.solicitud_datos.*`, en el controlador.
Route::get('/panel/verificacion/cambios-de-datos', [SolicitudesCambioDatosController::class, 'index'])
    ->name('panel.verificacion.cambios-de-datos.index');

Route::get('/panel/verificacion/cambios-de-datos/{solicitud}', [SolicitudesCambioDatosController::class, 'show'])
    ->whereNumber('solicitud')
    ->name('panel.verificacion.cambios-de-datos.show');

Route::post('/panel/verificacion/cambios-de-datos/{solicitud}/aprobar', [SolicitudesCambioDatosController::class, 'aprobar'])
    ->whereNumber('solicitud')
    ->name('panel.verificacion.cambios-de-datos.aprobar');

Route::post('/panel/verificacion/cambios-de-datos/{solicitud}/rechazar', [SolicitudesCambioDatosController::class, 'rechazar'])
    ->whereNumber('solicitud')
    ->name('panel.verificacion.cambios-de-datos.rechazar');

// Fotos de drones (ADR 0096, F2b y F4; ADR 0091): la cola de las fotos de todos los drones y su revisión (aprobar, o
// rechazar con motivo). Permisos `verificacion.foto_dron.ver` y `verificacion.foto_dron.revisar`, en el controlador.
Route::get('/panel/verificacion/fotos-de-drones', [FotosDeDronController::class, 'index'])
    ->name('panel.verificacion.fotos-de-drones.index');

Route::post('/panel/verificacion/fotos-de-drones/{foto}/revisar', [FotosDeDronController::class, 'revisar'])
    ->whereNumber('foto')
    ->name('panel.verificacion.fotos-de-drones.revisar');

// Cola de revisión de documentos de verificación (ADR 0032, punto 3; movida de Proveedores a Verificación
// en la F-A del ADR 0100 — rutas, nombres y permisos sin cambios).
Route::get('/panel/verificacion/documentos', [DocumentosPanelController::class, 'index'])
    ->name('panel.verificacion.documentos.index');

Route::get('/panel/verificacion/documentos/{documento}/archivo', [DocumentosPanelController::class, 'archivo'])
    ->whereNumber('documento')
    ->middleware('sesion.solo-lectura')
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
