<?php

use App\Dominios\Seguridad\Infraestructura\Http\Presentacion\EtiquetaDePermiso;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Tests\TestCase;

// Las dos últimas pruebas ejercen EtiquetaDePermiso con `trans()`, que necesita
// la app de Laravel levantada (el resto del archivo es PHPUnit puro).
uses(TestCase::class);

/*
 * Compuerta del catálogo de nombres legibles (`lang/es/permisos.php`) que pide
 * Sistema › Roles. Un permiso nuevo en `SeguridadSeeder::PERMISOS` sin su
 * entrada acá se vería con su clave técnica cruda en la pantalla — esta
 * prueba lo atrapa antes de que llegue a producción.
 *
 * También cierra la puerta a las palabras que el dueño sacó de la vista:
 * ningún nombre legible dice «proveedor» ni «dueño» (toda cuenta de campo es
 * un operador) ni «terreno» (es una propiedad).
 */

function constantePermisos(): array
{
    return (new ReflectionClassConstant(SeguridadSeeder::class, 'PERMISOS'))->getValue();
}

function catalogoDePermisosLegibles(): array
{
    return require dirname(__DIR__, 3).'/lang/es/permisos.php';
}

it('todo permiso sembrado tiene un nombre legible en el catálogo', function () {
    $codigos = array_keys(constantePermisos());
    $nombres = catalogoDePermisosLegibles()['nombres'];

    $faltantes = array_values(array_filter(
        $codigos,
        fn (string $codigo): bool => ! isset($nombres[$codigo]) || trim((string) $nombres[$codigo]) === '',
    ));

    expect($faltantes)->toBe(
        [],
        "Permisos sin nombre legible en lang/es/permisos.php (se verían con su clave cruda):\n  ".implode("\n  ", $faltantes),
    );
});

it('todo módulo de permiso sembrado tiene un nombre legible', function () {
    $codigos = array_keys(constantePermisos());
    $modulos = catalogoDePermisosLegibles()['modulos'];

    $prefijos = array_unique(array_map(fn (string $codigo): string => explode('.', $codigo)[0], $codigos));
    $faltantes = array_values(array_filter($prefijos, fn (string $prefijo): bool => ! isset($modulos[$prefijo])));

    expect($faltantes)->toBe([], "Módulos de permiso sin nombre legible:\n  ".implode("\n  ", $faltantes));
});

it('ningún nombre legible de permiso dice proveedor, dueño o terreno', function () {
    $catalogo = catalogoDePermisosLegibles();
    $prohibidas = ['proveedor', 'dueño', 'dueno', 'terreno'];
    $encontradas = [];

    foreach ([...$catalogo['nombres'], ...$catalogo['modulos']] as $clave => $nombre) {
        foreach ($prohibidas as $palabra) {
            if (mb_stripos((string) $nombre, $palabra) !== false) {
                $encontradas[] = "{$clave} => {$nombre} (contiene «{$palabra}»)";
            }
        }
    }

    expect($encontradas)->toBe([], "Nombres legibles con palabras retiradas de la vista:\n  ".implode("\n  ", $encontradas));
});

it('EtiquetaDePermiso::nombre devuelve el nombre legible y cae al código si falta', function () {
    expect(EtiquetaDePermiso::nombre('seguridad.rol.asignar_permiso'))->toBe('Otorgar o quitar permisos a un rol');
    expect(EtiquetaDePermiso::nombre('modulo.entidad.accion_inexistente'))->toBe('modulo.entidad.accion_inexistente');
});

it('EtiquetaDePermiso::modulo devuelve el nombre legible del módulo y cae al prefijo si falta', function () {
    expect(EtiquetaDePermiso::modulo('proveedores.proveedor.aprobar'))->toBe('Operadores');
    expect(EtiquetaDePermiso::modulo('inexistente.entidad.accion'))->toBe('inexistente');
});
