<?php

use Illuminate\Support\Facades\Route;

/*
 * Reorganización del panel, fase 1 (`docs/diseno/reorganizacion-panel.md` §3.2): cada URL vieja de `GET` de las cuentas
 * de la cola de documentos y de los cambios de datos responde 301 a la nueva, con el mismo resto del camino y la misma query string, para que
 * los marcadores, los correos y los avisos guardados con la URL vieja sigan funcionando. Las de `POST`, `PUT` y
 * `DELETE` no se redirigen (un 301 las convierte en `GET`): se renombraron con sus formularios.
 */

dataset('rutas movidas', [
    'clientes, listado' => ['/panel/clientes', '/panel/cuentas/clientes'],
    'clientes, alta' => ['/panel/clientes/crear', '/panel/cuentas/clientes/crear'],
    'clientes, ficha con filtros' => ['/panel/clientes/7?pestana=documentos&q=ana', '/panel/cuentas/clientes/7?pestana=documentos&q=ana'],
    'proveedores, listado con filtros' => ['/panel/proveedores?estado=pendiente', '/panel/cuentas/proveedores?estado=pendiente'],
    'proveedores, ficha' => ['/panel/proveedores/12', '/panel/cuentas/proveedores/12'],
    'operadores, listado' => ['/panel/operadores', '/panel/cuentas/operadores'],
    'operadores, ficha' => ['/panel/operadores/3', '/panel/cuentas/operadores/3'],
    'drones, listado' => ['/panel/drones-flota', '/panel/cuentas/drones'],
    'drones, ficha' => ['/panel/drones-flota/9', '/panel/cuentas/drones/9'],
    'drones, foto' => ['/panel/drones-flota/fotos/4/archivo?variante=miniatura', '/panel/cuentas/drones/fotos/4/archivo?variante=miniatura'],
    'documentos, cola' => ['/panel/documentos?sujeto=cliente', '/panel/verificacion/documentos?sujeto=cliente'],
    'documentos, archivo' => ['/panel/documentos/5/archivo', '/panel/verificacion/documentos/5/archivo'],
    'cambios de datos, cola con filtro' => ['/panel/solicitudes-datos?estado=pendiente', '/panel/verificacion/cambios-de-datos?estado=pendiente'],
    'cambios de datos, ficha' => ['/panel/solicitudes-datos/8', '/panel/verificacion/cambios-de-datos/8'],
]);

it('la URL vieja de GET responde 301 a la nueva con la misma query string', function (string $vieja, string $nueva) {
    $this->get($vieja)->assertStatus(301)->assertRedirect($nueva);
})->with('rutas movidas');

it('cada URL nueva existe como ruta GET del panel', function (string $vieja, string $nueva) {
    $camino = ltrim((string) parse_url($nueva, PHP_URL_PATH), '/');
    $ruta = Route::getRoutes()->match(request()->create('/'.$camino, 'GET'));

    expect($ruta->getName())->toStartWith('panel.')
        ->and($ruta->getName())->toMatch('/^panel\.(cuentas|verificacion)\./');
})->with('rutas movidas');

it('las rutas de POST y DELETE viejas ya no existen: se renombraron con sus formularios', function () {
    foreach (['panel.clientes.', 'panel.proveedores.', 'panel.operadores.', 'panel.drones-flota.', 'panel.documentos.', 'panel.solicitudes-datos.'] as $prefijo) {
        foreach (Route::getRoutes() as $ruta) {
            expect((string) $ruta->getName())->not->toStartWith($prefijo);
        }
    }

    $this->post('/panel/clientes/1/aprobar')->assertStatus(405);
    $this->post('/panel/solicitudes-datos/1/aprobar')->assertStatus(405);
});
