<?php

use App\Dominios\Flota\Infraestructura\Http\Controllers\Web\DronesController as DronesFlotaController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Flota: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
*/

Route::get('/panel/cuentas/drones', [DronesFlotaController::class, 'index'])
    ->name('panel.cuentas.drones.index');

Route::get('/panel/cuentas/drones/fotos/{foto}/archivo', [DronesFlotaController::class, 'foto'])
    ->whereNumber('foto')
    ->middleware('sesion.solo-lectura')
    ->name('panel.cuentas.drones.foto');

Route::post('/panel/cuentas/drones/fotos/{foto}/revisar', [DronesFlotaController::class, 'revisarFoto'])
    ->whereNumber('foto')
    ->name('panel.cuentas.drones.foto-revisar');

Route::get('/panel/cuentas/drones/crear', [DronesFlotaController::class, 'create'])
    ->name('panel.cuentas.drones.create');

Route::post('/panel/cuentas/drones', [DronesFlotaController::class, 'store'])
    ->name('panel.cuentas.drones.store');

Route::get('/panel/cuentas/drones/{dron}', [DronesFlotaController::class, 'show'])
    ->whereNumber('dron')
    ->name('panel.cuentas.drones.show');

Route::post('/panel/cuentas/drones/{dron}/resolver', [DronesFlotaController::class, 'resolver'])
    ->whereNumber('dron')
    ->name('panel.cuentas.drones.resolver');

Route::post('/panel/cuentas/drones/{dron}/fotos', [DronesFlotaController::class, 'subirFoto'])
    ->whereNumber('dron')
    ->name('panel.cuentas.drones.subir-foto');
