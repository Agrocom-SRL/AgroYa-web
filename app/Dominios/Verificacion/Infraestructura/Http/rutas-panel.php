<?php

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
