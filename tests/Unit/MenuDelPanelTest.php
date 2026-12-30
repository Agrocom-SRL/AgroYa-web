<?php

/*
 * Fija el árbol del menú del panel (docs/especificacion/marketplace.md §10.4):
 * Inicio y seis módulos —Mercado, Cuentas, Verificación, Atención, Seguridad y
 * Sistema— con sus ítems en orden (24 en total; reorganización del panel, fase 1, más «Fotos de
 * drones» del ADR 0096 F2b y «Propiedades» de la F7, menos «Penalizaciones» (ADR 0111), menos «Mapa» del ADR 0080 y «Proveedores» de la F5). Lee
 * el código del `SecMenuSeeder` (única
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
        'solicitudes' => ['solicitudes', 'metricas', 'calificaciones', 'cultivos'],
        'cuentas' => ['clientes', 'operadores', 'propiedades', 'drones'],
        'verificacion' => ['documentos', 'fotos_de_drones', 'cambios_de_datos'],
        'atencion' => ['soporte', 'reclamos', 'reportes_chat'],
        'seguridad' => ['usuarios', 'roles', 'bitacora'],
        'sistema' => ['organizacion', 'avisos', 'configuracion', 'legal', 'preferentes'],
    ]);
});

it('el menú tiene 24 ítems y Zonas ya no está', function () use ($raiz) {
    $total = array_sum(array_map('count', menuSembrado($raiz)));
    expect($total)->toBe(24);

    $codigo = (string) file_get_contents($raiz.'/database/seeders/Catalogo/SecMenuSeeder.php');
    expect($codigo)
        ->not->toContain("'zonas', 'pin_drop'")
        ->toContain("'menu.sistema.items.zonas'");
});

it('las etiquetas dicen lo que hay, sin adjetivos obvios ni repetir el módulo', function () use ($raiz) {
    /** @var array<string, array<string, mixed>> $lang */
    $lang = require $raiz.'/lang/es/menu.php';

    // Dentro de Cuentas, cada ítem es un tipo de cuenta; el módulo Proveedores ya no existe. Su ítem
    // tampoco se siembra más (ADR 0096, F5: se absorbió en la ficha de Operadores), pero la clave de
    // texto se conserva porque todavía la usa la fila retirada en una base que ya tenía el ítem viejo.
    expect($lang['cuentas']['label'])->toBe('Cuentas')
        ->and($lang['cuentas']['items']['proveedores'])->toBe('Proveedores')
        ->and($lang['verificacion']['label'])->toBe('Verificación')
        ->and($lang)->not->toHaveKey('proveedores')
        ->and($lang['solicitudes']['descripcion'])->toContain('calificaciones que reciben operadores y clientes');

    foreach (['solicitudes', 'cuentas', 'verificacion', 'atencion', 'seguridad', 'sistema'] as $modulo) {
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
    $rutas = implode("\n", array_map('file_get_contents', array_merge([$raiz.'/routes/web.php'], glob($raiz.'/app/Dominios/*/Infraestructura/Http/rutas-panel.php') ?: [])));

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

it('renombra el módulo Proveedores a Cuentas con su misma fila y mueve los ítems conservando la suya', function () use ($raiz) {
    $codigo = (string) file_get_contents($raiz.'/database/seeders/Catalogo/SecMenuSeeder.php');

    expect($codigo)
        ->toContain("\$this->renombrarModulo('proveedores', 'cuentas');")
        ->toContain("\$this->mover('menu.atencion.items.clientes', 'menu.cuentas.items.clientes', \$cuentas, 1);")
        ->toContain("\$this->mover('menu.proveedores.items.drones_flota', 'menu.cuentas.items.drones', \$cuentas, 4);")
        ->toContain("\$this->mover('menu.proveedores.items.documentos', 'menu.verificacion.items.documentos', \$verificacion, 1);")
        ->toContain("\$this->mover('menu.atencion.items.solicitudes_datos', 'menu.verificacion.items.cambios_de_datos', \$verificacion, 2);");

    $migracion = (string) file_get_contents($raiz.'/database/migrations/2027_01_23_100000_reorganiza_el_menu_en_cuentas_y_verificacion.php');

    expect($migracion)
        ->toContain('public function down(): void')
        ->toContain("'menu.proveedores.items.documentos' => ['menu.verificacion.items.documentos', 'menu.verificacion.label', 1, 'panel.verificacion.documentos.index'")
        ->toContain("'menu.atencion.items.solicitudes_datos' => ['menu.verificacion.items.cambios_de_datos', 'menu.verificacion.label', 2, 'panel.verificacion.cambios-de-datos.index'");
});

it('F5 (ADR 0096): Proveedores no se siembra y se da de baja en una base ya sembrada', function () use ($raiz) {
    $codigo = (string) file_get_contents($raiz.'/database/seeders/Catalogo/SecMenuSeeder.php');

    expect($codigo)
        ->not->toContain("'cuentas', 'proveedores', 'local_shipping'")
        ->toContain("'menu.cuentas.items.proveedores',");

    $migracion = (string) file_get_contents($raiz.'/database/migrations/2027_02_01_100000_retira_proveedores_del_menu.php');

    expect($migracion)
        ->toContain("'menu.cuentas.items.proveedores'")
        ->toContain('public function down(): void')
        ->toContain("'deleted_at' => null");
});
