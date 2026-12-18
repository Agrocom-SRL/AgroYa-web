<?php

/*
 * Acoplamiento entre módulos de la capa Http (ADR 0003, regla 2; ADR 0096).
 * ArquitecturaModulosTest ya prohíbe importar Eloquent, Aplicacion y Dominio
 * de otro módulo. Aquí se vigilan dos formas más de acoplarse:
 *   1. importar clases de Infraestructura\Http de otro módulo;
 *   2. incluir, extender o llamar vistas con el espacio de nombres de otro
 *      módulo (@include, @extends, @component, view()).
 * Compartido y resources/views/components quedan permitidos.
 *
 * Las infracciones que existían al crear esta prueba están en listas de
 * excepciones temporales. SOLO PUEDEN ACHICARSE: una infracción nueva falla
 * la prueba, y una excepción que ya no existe también falla, para obligar a
 * borrarla de la lista.
 */

/** Clases de Http ajenas: «archivo origen» => «clase ajena». Hoy vacía; solo puede achicarse. */
const EXCEPCIONES_HTTP_AJENO = [
];

/** Vistas ajenas (Flota y Solicitudes usan parciales de Proveedores). Ordenada; solo puede achicarse. */
const EXCEPCIONES_VISTA_AJENA = [
    'app/Dominios/Flota/Infraestructura/Http/Views/pages/drones/show.blade.php => proveedores::pages._boton-eliminar-aprobacion',
    'app/Dominios/Flota/Infraestructura/Http/Views/pages/drones/show.blade.php => proveedores::pages._maquina-estado-aprobacion',
    'app/Dominios/Flota/Infraestructura/Http/Views/pages/drones/show.blade.php => proveedores::pages._modales-aprobacion',
    'app/Dominios/Solicitudes/Infraestructura/Http/Views/pages/clientes/show.blade.php => proveedores::pages._cambiar-celular',
    'app/Dominios/Solicitudes/Infraestructura/Http/Views/pages/clientes/show.blade.php => proveedores::pages._cambiar-correo',
    'app/Dominios/Solicitudes/Infraestructura/Http/Views/pages/clientes/show.blade.php => proveedores::pages._documentos-sujeto',
    'app/Dominios/Solicitudes/Infraestructura/Http/Views/pages/clientes/show.blade.php => proveedores::pages._espera-de-cuenta',
];

/**
 * @return array{0: list<string>, 1: list<string>} Infracciones de clases Http
 *                                                 ajenas y de vistas ajenas, como «origen => destino».
 */
function infraccionesDeAcoplamiento(): array
{
    $raiz = dirname(__DIR__, 2);
    $dominios = $raiz.'/app/Dominios';
    $modulos = array_map('basename', glob($dominios.'/*', GLOB_ONLYDIR) ?: []);
    $modulos = array_values(array_diff($modulos, ['Compartido']));
    $espacios = [];
    foreach ($modulos as $modulo) {
        $espacios[strtolower($modulo)] = $modulo;
    }

    $clases = [];
    $vistas = [];
    $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dominios, FilesystemIterator::SKIP_DOTS));
    foreach ($iterador as $archivo) {
        $ruta = $archivo->getPathname();
        $relativa = substr($ruta, strlen($raiz) + 1);
        $propio = explode('/', substr($ruta, strlen($dominios) + 1))[0];
        if ($propio === 'Compartido') {
            continue;
        }
        $contenido = (string) file_get_contents($ruta);

        if (str_ends_with($ruta, '.php') && ! str_ends_with($ruta, '.blade.php')) {
            if (preg_match_all('/App\\\\Dominios\\\\(\w+)\\\\Infraestructura\\\\Http\\\\([\w\\\\]+)/', $contenido, $m, PREG_SET_ORDER)) {
                foreach ($m as $c) {
                    if ($c[1] !== $propio && $c[1] !== 'Compartido') {
                        $clases[] = "{$relativa} => {$c[1]}\\Http\\{$c[2]}";
                    }
                }
            }
        }

        if (str_ends_with($ruta, '.blade.php')) {
            $patron = '/(?:@(?:include|includeIf|includeWhen|includeUnless|includeFirst|extends|component|each)\s*\(|\bview\s*\()[^)]*?[\'"](\w+)::([\w.\-]+)[\'"]/';
            if (preg_match_all($patron, $contenido, $m, PREG_SET_ORDER)) {
                foreach ($m as $c) {
                    if (isset($espacios[$c[1]]) && $espacios[$c[1]] !== $propio) {
                        $vistas[] = "{$relativa} => {$c[1]}::{$c[2]}";
                    }
                }
            }
        }
    }

    $clases = array_values(array_unique($clases));
    $vistas = array_values(array_unique($vistas));
    sort($clases);
    sort($vistas);

    return [$clases, $vistas];
}

test('ningún módulo importa clases de Infraestructura\Http de otro módulo', function () {
    [$hallados] = infraccionesDeAcoplamiento();

    expect(array_values(array_diff($hallados, EXCEPCIONES_HTTP_AJENO)))
        ->toBe([], 'Infracción nueva: un módulo usa Http de otro (muévelo a Compartido o a un Contrato).');
    expect(array_values(array_diff(EXCEPCIONES_HTTP_AJENO, $hallados)))
        ->toBe([], 'La excepción ya no existe: bórrala de EXCEPCIONES_HTTP_AJENO.');
});

test('ninguna vista Blade de un módulo incluye vistas de otro módulo', function () {
    [, $hallados] = infraccionesDeAcoplamiento();

    expect(array_values(array_diff($hallados, EXCEPCIONES_VISTA_AJENA)))
        ->toBe([], 'Infracción nueva: una vista usa otro módulo (muévela a resources/views/components o al módulo dueño).');
    expect(array_values(array_diff(EXCEPCIONES_VISTA_AJENA, $hallados)))
        ->toBe([], 'La excepción ya no existe: bórrala de EXCEPCIONES_VISTA_AJENA.');
});
