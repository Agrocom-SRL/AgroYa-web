<?php

use App\Dominios\Legal\Infraestructura\Http\Controllers\Web\LegalController;
use Illuminate\Support\Facades\Route;

/*
| Rutas del panel del módulo Legal: las carga `routes/web.php` dentro del grupo
| `auth:interno` + `contrasena.cambiada`, `rol.activo`, `origen.navegacion`.
| Editor de documentos legales versionados (ADR 0099 punto 7), bajo Panel › Organización.
*/

Route::get('/panel/organizacion/legal', [LegalController::class, 'index'])
    ->name('panel.organizacion.legal.index');

Route::get('/panel/organizacion/legal/{documento}', [LegalController::class, 'show'])
    ->name('panel.organizacion.legal.show');

Route::post('/panel/organizacion/legal/{documento}/borrador', [LegalController::class, 'guardarBorrador'])
    ->name('panel.organizacion.legal.borrador.store');

Route::post('/panel/organizacion/legal/{documento}/versiones/{version}/publicar', [LegalController::class, 'publicar'])
    ->whereNumber('version')
    ->name('panel.organizacion.legal.publicar');

Route::post('/panel/organizacion/legal/{documento}/vista-previa', [LegalController::class, 'vistaPrevia'])
    ->name('panel.organizacion.legal.vista-previa');

Route::get('/panel/organizacion/legal/{documento}/versiones/{version}', [LegalController::class, 'verVersion'])
    ->whereNumber('version')
    ->name('panel.organizacion.legal.versiones.show');

Route::get('/panel/organizacion/legal/{documento}/sesion', [LegalController::class, 'sesion'])
    ->name('panel.organizacion.legal.sesion');
