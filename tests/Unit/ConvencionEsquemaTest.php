<?php

/*
 * La convención de nombres del esquema (docs/base-de-datos/convencion.md),
 * leída de las migraciones sin base de datos. Cubre lo que se escribe a mano:
 * tablas, columnas de clave foránea y los nombres explícitos de índices,
 * claves foráneas y CHECK. Lo que Laravel nombra solo y las columnas de cada
 * CHECK los revisa bin/probar-esquema-mariadb contra information_schema.
 */

require_once dirname(__DIR__, 2).'/bin/lib/ConvencionEsquema.php';

/**
 * Cada `Schema::create` de las migraciones, con el texto de su cuerpo y el
 * SQL crudo que la sigue en el mismo archivo.
 *
 * @return list<array{archivo: string, tabla: string, cuerpo: string}>
 */
function convencionTablas(): array
{
    $tablas = [];

    foreach (glob(dirname(__DIR__, 2).'/database/migrations/*.php') ?: [] as $archivo) {
        $texto = (string) file_get_contents($archivo);

        if (preg_match_all("/Schema::create\\('([a-z0-9_]+)'/", $texto, $m, PREG_OFFSET_CAPTURE) === 0) {
            continue;
        }

        foreach ($m[1] as $i => [$tabla, $desde]) {
            $hasta = $m[0][$i + 1][1] ?? strlen($texto);
            $tablas[] = ['archivo' => basename($archivo), 'tabla' => $tabla, 'cuerpo' => substr($texto, $desde, $hasta - $desde)];
        }
    }

    return $tablas;
}

/**
 * Columnas generadas del cuerpo => su columna base.
 *
 * @return array<string, string>
 */
function convencionBases(string $cuerpo): array
{
    preg_match_all("/->\\w+\\('([a-z0-9_]+)'[^;]*?->(?:virtualAs|storedAs)\\('CASE WHEN .*? THEN (?:LOWER\\()?`([a-z0-9_]+)`/", $cuerpo, $m, PREG_SET_ORDER);

    $bases = [];
    foreach ($m as [, $columna, $base]) {
        $bases[$columna] = $base;
    }

    return $bases;
}

test('el descubrimiento encuentra las tablas de las migraciones', function () {
    expect(array_column(convencionTablas(), 'tabla'))
        ->toContain('sec_usuarios')
        ->toContain('neg_ofertas')
        ->toContain('sessions');
});

test('cada tabla lleva prefijo de módulo, entidad en plural y cabe en el límite', function () {
    $violaciones = [];

    foreach (convencionTablas() as $t) {
        array_push($violaciones, ...ConvencionEsquema::violacionesDeTabla($t['tabla']));
    }

    expect($violaciones)->toBe([]);
});

test('las claves foráneas se llaman <entidad>_id, <entidad>_codigo o <acción>_por', function () {
    $violaciones = [];

    foreach (convencionTablas() as $t) {
        if (in_array($t['tabla'], ConvencionEsquema::TABLAS_DEL_FRAMEWORK, true)) {
            continue;
        }

        preg_match_all("/->foreignId\\('([a-z0-9_]+)'\\)/", $t['cuerpo'], $m);
        foreach ($m[1] as $columna) {
            if (! ConvencionEsquema::esColumnaDeClaveForanea($columna)) {
                $violaciones[] = "{$t['tabla']}.{$columna}";
            }
        }
    }

    expect($violaciones)->toBe([]);
});

test('los índices con nombre explícito se llaman <tabla>_<columnas>_unique|_index', function () {
    $violaciones = [];

    foreach (convencionTablas() as $t) {
        $bases = convencionBases($t['cuerpo']);
        preg_match_all("/->(unique|index)\\(\\[([^\\]]*)\\],\\s*'([a-z0-9_]+)'\\)/", $t['cuerpo'], $m, PREG_SET_ORDER);

        foreach ($m as [, $tipo, $lista, $nombre]) {
            preg_match_all("/'([a-z0-9_]+)'/", $lista, $columnas);
            $esperado = ConvencionEsquema::nombreDeIndice($t['tabla'], $columnas[1], $tipo === 'unique', $bases);

            if (! ConvencionEsquema::cumple($nombre, $esperado, $t['tabla'], $tipo)) {
                $violaciones[] = "{$nombre} (se espera {$esperado})";
            }
        }
    }

    expect($violaciones)->toBe([]);
});

test('las claves foráneas con nombre explícito se llaman <tabla>_<columnas>_foreign y llevan el prefijo de tablas', function () {
    $violaciones = [];

    foreach (convencionTablas() as $t) {
        // El nombre de una restricción es único en toda la base: el explícito
        // se escribe con DB::getTablePrefix() para no chocar con otro sistema.
        preg_match_all("/->(?:constrained\\('[a-z0-9_]+', '[a-z0-9_]+', |foreign\\((?:'[a-z0-9_]+'|\\[[^\\]]*\\]), )'([a-z0-9_]+)'\\)/", $t['cuerpo'], $sinPrefijo);
        foreach ($sinPrefijo[1] as $nombre) {
            $violaciones[] = "{$nombre} (sin DB::getTablePrefix())";
        }

        preg_match_all("/->foreignId\\('([a-z0-9_]+)'\\)[^;]*?->constrained\\('[a-z0-9_]+', '[a-z0-9_]+', DB::getTablePrefix\\(\\)\\.'([a-z0-9_]+)'\\)/", $t['cuerpo'], $m, PREG_SET_ORDER);
        preg_match_all("/->foreign\\((\\[[^\\]]*\\]|'[a-z0-9_]+'), DB::getTablePrefix\\(\\)\\.'([a-z0-9_]+)'\\)/", $t['cuerpo'], $n, PREG_SET_ORDER);

        foreach ([...$m, ...$n] as [, $columnas, $nombre]) {
            preg_match_all('/([a-z0-9_]+)/', $columnas, $lista);
            $esperado = ConvencionEsquema::nombre($t['tabla'], $lista[1], 'foreign');

            if (! ConvencionEsquema::cumple($nombre, $esperado, $t['tabla'], 'foreign')) {
                $violaciones[] = "{$nombre} (se espera {$esperado})";
            }
        }
    }

    expect($violaciones)->toBe([]);
});

test('los CHECK se llaman <tabla>_<columnas>_check y llevan el prefijo de tablas', function () {
    $violaciones = [];

    foreach (convencionTablas() as $t) {
        preg_match_all('/ADD CONSTRAINT `([^`]+)`/', $t['cuerpo'], $m);

        foreach ($m[1] as $nombre) {
            $sin = str_replace('{$p}', '', $nombre);

            if (! str_starts_with($nombre, '{$p}') || ! str_starts_with($sin, $t['tabla'].'_') || ! str_ends_with($sin, '_check') || strlen($sin) > ConvencionEsquema::LIMITE) {
                $violaciones[] = $nombre;
            }
        }
    }

    expect($violaciones)->toBe([]);
});

/*
 * La regla probándose a sí misma con nombres sintéticos.
 */

test('la regla de nombres arma el nombre completo y abrevia solo cuando no cabe', function () {
    expect(ConvencionEsquema::nombreDeIndice('neg_ofertas', ['solicitud_id_vigente', 'proveedor_id_vigente'], true, [
        'solicitud_id_vigente' => 'solicitud_id', 'proveedor_id_vigente' => 'proveedor_id',
    ]))->toBe('neg_ofertas_solicitud_id_proveedor_id_vigente_unique')
        ->and(ConvencionEsquema::nombre('sol_solicitudes_servicio', ['departamento_codigo', 'provincia_codigo'], 'foreign'))
        ->toBe('sol_solicitudes_servicio_departamento_provincia_foreign')
        ->and(ConvencionEsquema::nombre('neg_ofertas', ['estado', 'vence_en'], 'index'))->toBe('neg_ofertas_estado_vence_en_index');
});

test('la regla de tablas rechaza el singular, el inglés sin prefijo y los prefijos sin registrar', function (string $tabla, bool $cumple) {
    expect(ConvencionEsquema::violacionesDeTabla($tabla) === [])->toBe($cumple);
})->with([
    'plural con prefijo' => ['sec_usuarios', true],
    'pivote padre singular, hijos plural' => ['sec_usuario_roles', true],
    'núcleo plural y complemento singular' => ['sec_tokens_dispositivo', true],
    'singular' => ['sec_user', false],
    'sin prefijo' => ['usuarios', false],
    'prefijo sin registrar' => ['xyz_usuarios', false],
    'del framework' => ['sessions', true],
]);
