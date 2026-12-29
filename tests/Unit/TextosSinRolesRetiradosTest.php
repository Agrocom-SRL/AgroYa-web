<?php

/*
 * Solo hay cuentas de cliente y de operador: ningún texto visible nombra a un
 * encargado, proveedor, titular, integrante, vinculado o tercero en el sentido
 * retirado. Revisa los VALORES de `lang/es` (las claves, las variables `:titular`
 * y los nombres internos no se ven) y el texto literal de las vistas Blade.
 *
 * Las excepciones son textos exactos con su motivo: si el texto cambia, la
 * excepción deja de valer y hay que decidir de nuevo.
 */

const ROLES_RETIRADOS_PATRON = '/(?<![\p{L}_])(encargad[oa]s?|proveedor(?:es|as?)?|titular(?:es)?|integrantes?|vinculad[oa]s?|tercer[oa]s?)(?![\p{L}_])/iu';

/** Archivos fuera de la revisión, con su motivo. */
const ROLES_RETIRADOS_ARCHIVOS_FUERA = [
    // Equipos de trabajo de la oficina: sus integrantes son personal, no cuentas de las apps.
    'personal.php',
    // Documentos legales: cambian como versión nueva, en borrador aparte.
    'legal.php',
];

/** Clave de idioma => texto exacto permitido. */
const ROLES_RETIRADOS_EXCEPCIONES = [
    // Fila retirada del menú (ADR 0096): no se muestra; solo la conserva una base que aún la tiene.
    'menu.cuentas.items.proveedores' => 'Proveedores',
    // Encargado del CAMPO del cliente, no de una empresa que presta el servicio.
    'sitio.inicio.roles.cliente.para' => 'Para dueños de campo y encargados',
    // Equipos de trabajo de la oficina (módulo Personal).
    'seguridad.bitacora.entidades.per_equipo_integrantes' => 'Integrantes de equipo',
    'operaciones.trabajos.aside_cuadrilla_integrantes' => 'Integrantes',
    'ui.tabla.col_integrantes' => 'Integrantes',
    // Terceros: personas ajenas al servicio.
    'negociacion.panel.reportes.motivo.datos_de_terceros' => 'Datos de terceros',
    'reclamos.motivo.dano_a_cultivos_o_terceros' => 'Daño a cultivos o a terceros',
];

/**
 * @param  array<array-key, mixed>  $catalogo
 * @return array<string, string> clave con puntos => texto, sin las variables `:nombre`
 */
function rolesRetiradosAplanar(array $catalogo, string $prefijo): array
{
    $plano = [];

    foreach ($catalogo as $clave => $valor) {
        $ruta = "{$prefijo}.{$clave}";

        if (is_array($valor)) {
            $plano += rolesRetiradosAplanar($valor, $ruta);
        } elseif (is_string($valor)) {
            $plano[$ruta] = $valor;
        }
    }

    return $plano;
}

/** Lo que una vista muestra escrito tal cual: sin comentarios, PHP, expresiones, directivas ni etiquetas. */
function rolesRetiradosTextoDeBlade(string $fuente): string
{
    $fuente = (string) preg_replace(
        [
            '/\{\{--.*?--\}\}/s',
            '/<!--.*?-->/s',
            '/@php\b(?!\s*\().*?@endphp/s',
            '/<\?php.*?(\?>|$)/s',
            '/<(script|style)\b.*?<\/\1>/s',
            '/\{!!.*?!!\}/s',
            '/\{\{.*?\}\}/s',
            // Directivas con sus argumentos, con paréntesis anidados.
            '/(?<![\p{L}\p{N}_])@\w+\s*(\((?:[^()\'"]++|\'(?:\\\\.|[^\'\\\\])*+\'|"(?:\\\\.|[^"\\\\])*+"|(?1))*+\))?/u',
        ],
        ' ',
        $fuente,
    );

    // De cada etiqueta queda solo el texto de los atributos que la persona lee.
    return (string) preg_replace_callback(
        '/<\/?[a-zA-Z][^<>"\']*+(?:(?:"[^"]*+"|\'[^\']*+\')[^<>"\']*+)*+>/s',
        static function (array $etiqueta): string {
            preg_match_all('/(?<![:\w-])(?:title|placeholder|alt|label|aria-label|detail|subtitle|data-ag-[\w-]+)\s*=\s*"([^"]*)"/', $etiqueta[0], $atributos);

            return ' '.implode(' ', $atributos[1]).' ';
        },
        $fuente,
    );
}

it('ningún texto de lang/es nombra un rol retirado', function (): void {
    $raiz = dirname(__DIR__, 2);
    $textos = [];

    foreach (glob("{$raiz}/lang/es/*.php") ?: [] as $archivo) {
        if (! in_array(basename($archivo), ROLES_RETIRADOS_ARCHIVOS_FUERA, true)) {
            $textos += rolesRetiradosAplanar(require $archivo, basename($archivo, '.php'));
        }
    }

    $textos += rolesRetiradosAplanar(json_decode((string) file_get_contents("{$raiz}/lang/es.json"), true), 'es.json');

    expect($textos)->not->toBeEmpty();

    $hallazgos = [];

    foreach ($textos as $clave => $texto) {
        $visible = (string) preg_replace('/:[a-zA-Z_]+/', ' ', $texto);

        if (preg_match(ROLES_RETIRADOS_PATRON, $visible) === 1 && (ROLES_RETIRADOS_EXCEPCIONES[$clave] ?? null) !== $texto) {
            $hallazgos[] = "{$clave}: {$texto}";
        }
    }

    expect($hallazgos)->toBe([]);

    // Una excepción que ya no corresponde a ningún texto se quita.
    foreach (ROLES_RETIRADOS_EXCEPCIONES as $clave => $texto) {
        expect($textos[$clave] ?? null)->toBe($texto, "Excepción sin uso: {$clave}");
    }
});

it('ninguna vista Blade escribe un rol retirado', function (): void {
    $raiz = dirname(__DIR__, 2);
    $vistas = [];

    foreach (["{$raiz}/app", "{$raiz}/resources"] as $carpeta) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS)) as $archivo) {
            if (str_ends_with($archivo->getFilename(), '.blade.php')) {
                $vistas[] = $archivo->getPathname();
            }
        }
    }

    expect($vistas)->not->toBeEmpty();

    $hallazgos = [];

    foreach ($vistas as $vista) {
        $texto = rolesRetiradosTextoDeBlade((string) file_get_contents($vista));

        if (preg_match_all(ROLES_RETIRADOS_PATRON, $texto, $coincidencias) > 0) {
            $hallazgos[] = str_replace("{$raiz}/", '', $vista).': '.implode(', ', $coincidencias[0]);
        }
    }

    expect($hallazgos)->toBe([]);
});

it('el recorte de Blade deja el texto escrito y descarta el código', function (): void {
    $vista = <<<'BLADE'
        {{-- El proveedor --}}
        @if ($proveedor->tipo === 'tercero')
            <x-atoms.input :value="$titular" name="proveedor" title="Titular de prueba" />
            <p class="integrante">{{ __('proveedores.titular') }} Encargado</p>
        @endif
        BLADE;

    preg_match_all(ROLES_RETIRADOS_PATRON, rolesRetiradosTextoDeBlade($vista), $coincidencias);

    expect($coincidencias[0])->toBe(['Titular', 'Encargado']);
});
