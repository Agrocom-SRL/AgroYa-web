<?php

/*
 * Fija el árbol del menú del panel (docs/especificacion/marketplace.md §10.4):
 * un acceso directo (Inicio → tablero) y cinco módulos —Mercado, Proveedores,
 * Atención, Seguridad y Sistema— con sus ítems en orden (15 en total). Lee el código del `SecMenuSeeder` (única
 * fuente del menú) sin tocar la base, y comprueba que cada ítem tenga su
 * texto en `lang/es/menu.php` y su ruta en `routes/web.php`.
 *
 * Mover una pantalla de módulo es una decisión de producto: este test falla
 * para que el cambio sea consciente y quede escrito aquí y en la especificación.
 */

$raiz = dirname(__DIR__, 2);

/**
 * @return array<string, list<string>> módulo → ítems en el orden en que se siembran por `orden`
 */
function menuSembrado(string $raiz): array
{
    $codigo = (string) file_get_contents($raiz.'/database/seeders/Catalogo/SecMenuSeeder.php');

    preg_match_all(
        '/\$this->item\(\$(\w+), \'(\w+)\', \'(\w+)\', \'\w+\', (\d+), ruta: \'([^\']+)\', codigoPermiso: \'([^\']+)\'\)/',
        $codigo,
        $coincidencias,
        PREG_SET_ORDER,
    );

    $menu = [];

    foreach ($coincidencias as [, , $modulo, $item, $orden]) {
        $menu[$modulo][(int) $orden] = $item;
    }

    foreach ($menu as &$items) {
        ksort($items);
        $items = array_values($items);
    }

    return $menu;
}

it('siembra los módulos con sus ítems en este orden', function () use ($raiz) {
    expect(menuSembrado($raiz))->toBe([
        'inicio' => ['tablero', 'mapas'],
        'solicitudes' => ['metricas', 'solicitudes', 'calificaciones', 'cultivos', 'sanciones'],
        'proveedores' => ['proveedores', 'operadores', 'drones_flota', 'documentos'],
        'atencion' => ['clientes', 'reclamos', 'soporte', 'reportes_chat', 'solicitudes_datos'],
        'seguridad' => ['usuarios', 'roles', 'bitacora'],
        'sistema' => ['organizacion', 'avisos', 'configuracion', 'informe_cuentas_sin_telefono'],
    ]);
});

it('el menú tiene 23 ítems y Zonas ya no está', function () use ($raiz) {
    $total = array_sum(array_map('count', menuSembrado($raiz)));
    expect($total)->toBe(23);

    $codigo = (string) file_get_contents($raiz.'/database/seeders/Catalogo/SecMenuSeeder.php');
    expect($codigo)
        ->not->toContain("'zonas', 'pin_drop'")
        ->toContain("'menu.sistema.items.zonas'");
});

it('las etiquetas dicen lo que hay, sin adjetivos obvios ni repetir el módulo', function () use ($raiz) {
    /** @var array<string, array<string, mixed>> $lang */
    $lang = require $raiz.'/lang/es/menu.php';

    // Dentro de Proveedores, «Cuentas» son las cuentas de proveedores; la descripción del módulo lo aclara.
    expect($lang['proveedores']['items']['proveedores'])->toBe('Cuentas')
        ->and($lang['proveedores']['descripcion'])->toContain('personas y empresas que ofrecen el servicio')
        ->and($lang['solicitudes']['descripcion'])->toContain('calificaciones que reciben operadores y clientes');

    foreach (['solicitudes', 'proveedores', 'atencion', 'seguridad', 'sistema'] as $modulo) {
        foreach ($lang[$modulo]['items'] as $etiqueta) {
            expect($etiqueta)
                ->not->toBe($lang[$modulo]['label'])
                ->not->toMatch('/Directorio|registrad[oa]s|del panel|de servicios/u');
        }
    }
});

it('cada ítem del menú tiene su texto y su módulo tiene etiqueta y descripción', function () use ($raiz) {
    /** @var array<string, array<string, mixed>> $lang */
    $lang = require $raiz.'/lang/es/menu.php';
    $faltan = [];

    foreach (['label', 'descripcion'] as $campo) {
        if (! isset($lang['inicio'][$campo])) {
            $faltan[] = "menu.inicio.{$campo}";
        }
    }

    foreach (menuSembrado($raiz) as $modulo => $items) {
        foreach (['label', 'descripcion'] as $campo) {
            if (! isset($lang[$modulo][$campo])) {
                $faltan[] = "menu.{$modulo}.{$campo}";
            }
        }
        foreach ($items as $item) {
            if (! isset($lang[$modulo]['items'][$item])) {
                $faltan[] = "menu.{$modulo}.items.{$item}";
            }
        }
    }

    expect($faltan)->toBe([]);
});

it('cada ítem apunta a una ruta que existe', function () use ($raiz) {
    $codigo = (string) file_get_contents($raiz.'/database/seeders/Catalogo/SecMenuSeeder.php');
    $rutas = (string) file_get_contents($raiz.'/routes/web.php');

    preg_match_all('/ruta: \'([^\']+)\'/', $codigo, $m);
    $huerfanas = array_values(array_filter(
        array_unique($m[1]),
        fn (string $ruta) => ! str_contains($rutas, "->name('{$ruta}')"),
    ));

    expect($huerfanas)->toBe([]);
});

it('no siembra Auxiliares ni Equipos y da de baja lo que ya no va', function () use ($raiz) {
    $codigo = (string) file_get_contents($raiz.'/database/seeders/Catalogo/SecMenuSeeder.php');

    expect($codigo)
        ->not->toContain("'auxiliares', 'support_agent'")
        ->not->toContain("'equipos_flota', 'groups'")
        ->toContain("'menu.proveedores.items.auxiliares'")
        ->toContain("'menu.proveedores.items.equipos_flota'")
        ->toContain("'menu.catalogos.label'")
        ->toContain("'menu.solicitudes.items.tablero'")
        ->toContain("'menu.seguridad.items.dispositivos'")
        ->toContain("'menu.sistema.items.versiones_apk'");
    // Soporte volvió a Atención como la bandeja de tickets (ADR 0057); lo retirado era el módulo viejo del mismo nombre.
    expect($codigo)->toContain("'atencion', 'soporte', 'support_agent'");
});
