<?php

namespace App\Dominios\Legal\Infraestructura\Http;

/**
 * Traduce el contenido de un documento legal (`{titulo, titulo_pestana?, introduccion,
 * secciones}`) a los campos de texto del editor del panel y de vuelta, sin perder nada.
 *
 * Cada lista se edita como texto: los párrafos separados por una línea en blanco, los
 * ítems uno por línea, y las preguntas en bloques separados por una línea en blanco cuya
 * primera línea es la pregunta y el resto la respuesta. Los condicionales
 * (`{si, texto}`, que se completan con los datos de la empresa) no se editan aquí: viajan
 * como JSON en un campo oculto y vuelven intactos.
 */
final class FormularioLegal
{
    /** Campos de lista de una sección, en el orden en que el editor los muestra. */
    public const CAMPOS_DE_SECCION = ['parrafos', 'items', 'parrafos_finales', 'preguntas'];

    /** Una línea final del bloque de una pregunta que empieza así es el texto de su enlace. */
    public const MARCA_ENLACE = '→ ';

    /**
     * @param  array<string, mixed>  $contenido
     * @return array{titulo: string, titulo_pestana: string, introduccion: string, secciones: list<array<string, string>>}
     */
    public static function aFormulario(array $contenido): array
    {
        $secciones = [];

        foreach ($contenido['secciones'] ?? [] as $seccion) {
            $secciones[] = [
                'titulo' => (string) ($seccion['titulo'] ?? ''),
                'parrafos' => self::unirParrafos($seccion['parrafos'] ?? []),
                'items' => implode("\n", array_map('strval', $seccion['items'] ?? [])),
                'parrafos_finales' => self::unirParrafos($seccion['parrafos_finales'] ?? []),
                'preguntas' => implode("\n\n", array_map(
                    fn (array $p): string => trim(($p['pregunta'] ?? '')."\n".($p['respuesta'] ?? '')
                        .(isset($p['enlace']) ? "\n".self::MARCA_ENLACE.$p['enlace'] : '')),
                    $seccion['preguntas'] ?? [],
                )),
                'condicionales' => empty($seccion['condicionales'])
                    ? ''
                    : (string) json_encode($seccion['condicionales'], JSON_UNESCAPED_UNICODE),
            ];
        }

        return [
            'titulo' => (string) ($contenido['titulo'] ?? ''),
            'titulo_pestana' => (string) ($contenido['titulo_pestana'] ?? ''),
            'introduccion' => self::unirParrafos($contenido['introduccion'] ?? []),
            'secciones' => $secciones,
        ];
    }

    /**
     * Los campos del formulario, ya validados por `errores()`, como contenido del documento.
     * Una sección guarda solo las listas que tienen algo; el orden de las secciones es el
     * del formulario.
     *
     * @param  array<string, mixed>  $formulario
     * @return array<string, mixed>
     */
    public static function aContenido(array $formulario): array
    {
        $contenido = ['titulo' => trim((string) ($formulario['titulo'] ?? ''))];

        $pestana = trim((string) ($formulario['titulo_pestana'] ?? ''));
        if ($pestana !== '') {
            $contenido['titulo_pestana'] = $pestana;
        }

        $contenido['introduccion'] = self::parrafos((string) ($formulario['introduccion'] ?? ''));
        $contenido['secciones'] = [];

        foreach (array_values($formulario['secciones'] ?? []) as $campos) {
            $seccion = ['titulo' => trim((string) ($campos['titulo'] ?? ''))];

            $listas = [
                'parrafos' => self::parrafos((string) ($campos['parrafos'] ?? '')),
                'items' => self::lineas((string) ($campos['items'] ?? '')),
                'preguntas' => self::preguntas((string) ($campos['preguntas'] ?? '')),
                'condicionales' => self::condicionales((string) ($campos['condicionales'] ?? '')) ?? [],
                'parrafos_finales' => self::parrafos((string) ($campos['parrafos_finales'] ?? '')),
            ];

            foreach ($listas as $campo => $valores) {
                if ($valores !== []) {
                    $seccion[$campo] = $valores;
                }
            }

            $contenido['secciones'][] = $seccion;
        }

        return $contenido;
    }

    /**
     * Devuelve el contenido nuevo con el mismo orden de claves que el anterior, para que abrir y
     * guardar sin cambios deje el documento idéntico byte a byte. No cambia ningún valor.
     *
     * @param  array<array-key, mixed>  $nuevo
     * @param  array<array-key, mixed>  $anterior
     * @return array<array-key, mixed>
     */
    public static function conservarOrden(array $nuevo, array $anterior): array
    {
        if (array_is_list($nuevo)) {
            // Las secciones se emparejan por título (se pueden haber movido); lo demás, por posición.
            $porTitulo = [];
            foreach ($anterior as $elemento) {
                if (is_array($elemento) && isset($elemento['titulo'])) {
                    $porTitulo[$elemento['titulo']] = $elemento;
                }
            }

            foreach ($nuevo as $i => $valor) {
                if (is_array($valor)) {
                    $previo = $porTitulo[$valor['titulo'] ?? ''] ?? $anterior[$i] ?? [];
                    $nuevo[$i] = self::conservarOrden($valor, is_array($previo) ? $previo : []);
                }
            }

            return $nuevo;
        }

        $ordenado = [];
        foreach (array_keys($anterior) as $clave) {
            if (array_key_exists($clave, $nuevo)) {
                $ordenado[$clave] = $nuevo[$clave];
            } elseif ($anterior[$clave] === []) {
                $ordenado[$clave] = [];
            }
        }
        $ordenado += $nuevo;

        foreach ($ordenado as $clave => $valor) {
            if (is_array($valor) && is_array($anterior[$clave] ?? null)) {
                $ordenado[$clave] = self::conservarOrden($valor, $anterior[$clave]);
            }
        }

        return $ordenado;
    }

    /**
     * Qué cambia al publicar `$nuevo` sobre `$anterior`, para confirmarlo antes. Las secciones se
     * emparejan por título y, las que no, por posición (cambiaron de título).
     *
     * @param  array<string, mixed>  $anterior
     * @param  array<string, mixed>  $nuevo
     * @param  list<string>  $marcadores
     * @return array{cabecera: bool, orden: bool, agregadas: list<string>, quitadas: list<string>, modificadas: list<string>, marcadores: array<string, int>}
     */
    public static function cambios(array $anterior, array $nuevo, array $marcadores): array
    {
        $igual = function (mixed $a, mixed $b): bool {
            $ordenar = function (mixed $v) use (&$ordenar): mixed {
                if (is_array($v)) {
                    if (! array_is_list($v)) {
                        ksort($v);
                    }

                    return array_map($ordenar, $v);
                }

                return $v;
            };

            return $ordenar($a) === $ordenar($b);
        };

        $antes = array_values($anterior['secciones'] ?? []);
        $ahora = array_values($nuevo['secciones'] ?? []);
        $pares = [];
        $libres = $antes;

        foreach ($ahora as $i => $seccion) {
            foreach ($libres as $j => $previa) {
                if (($previa['titulo'] ?? '') === ($seccion['titulo'] ?? '')) {
                    $pares[$i] = $j;
                    unset($libres[$j]);
                    break;
                }
            }
        }

        $agregadas = [];
        $modificadas = [];

        // Renombradas: la sección libre de texto más parecido (aunque se hayan quitado otras).
        $cuerpo = function (array $seccion): string {
            unset($seccion['titulo']);
            ksort($seccion);

            return $seccion === [] ? '' : (string) json_encode($seccion, JSON_UNESCAPED_UNICODE);
        };

        foreach ($ahora as $i => $seccion) {
            if (isset($pares[$i])) {
                continue;
            }

            $mejor = null;
            $parecido = 50.0;

            foreach ($libres as $j => $previa) {
                similar_text($cuerpo($previa), $cuerpo($seccion), $porcentaje);

                if ($cuerpo($seccion) === '' && $cuerpo($previa) === '' && $i === $j) {
                    $porcentaje = 100.0;
                }

                if ($porcentaje > $parecido) {
                    $mejor = $j;
                    $parecido = $porcentaje;
                }
            }

            if ($mejor !== null) {
                $pares[$i] = $mejor;
                unset($libres[$mejor]);
            }
        }

        foreach ($ahora as $i => $seccion) {
            if (! isset($pares[$i])) {
                $agregadas[] = (string) ($seccion['titulo'] ?? '');
            } elseif (! $igual($antes[$pares[$i]], $seccion)) {
                $modificadas[] = (string) ($seccion['titulo'] ?? '');
            }
        }

        ksort($pares);
        $posiciones = array_values($pares);
        $ordenadas = $posiciones;
        sort($ordenadas);

        // Más largos primero: `:sitio` no debe contarse dentro de `:sitio_empresa`.
        usort($marcadores, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $patron = '/'.implode('|', array_map(fn (string $m): string => preg_quote($m, '/'), $marcadores)).'/';
        $contar = function (array $contenido) use ($patron): array {
            preg_match_all($patron, (string) json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $hallados);

            return array_count_values($hallados[0]);
        };
        $despues = $contar($nuevo);
        $faltan = [];

        foreach ($contar($anterior) as $marcador => $veces) {
            if ($veces > ($despues[$marcador] ?? 0)) {
                $faltan[$marcador] = $veces - ($despues[$marcador] ?? 0);
            }
        }

        $cabecera = fn (array $c): array => [$c['titulo'] ?? '', $c['titulo_pestana'] ?? '', $c['introduccion'] ?? []];

        return [
            'cabecera' => $cabecera($anterior) !== $cabecera($nuevo),
            'orden' => $posiciones !== $ordenadas,
            'agregadas' => $agregadas,
            'quitadas' => array_values(array_map(fn (array $s): string => (string) ($s['titulo'] ?? ''), $libres)),
            'modificadas' => $modificadas,
            'marcadores' => $faltan,
        ];
    }

    /**
     * Errores de forma que las reglas del FormRequest no ven: una pregunta sin respuesta o
     * condicionales que no son la lista `{si, texto}` que vino del servidor.
     *
     * @param  array<string, mixed>  $formulario
     * @return array<string, string> campo => clave de lang
     */
    public static function errores(array $formulario): array
    {
        $errores = [];

        foreach ($formulario['secciones'] ?? [] as $indice => $campos) {
            foreach (self::bloques((string) ($campos['preguntas'] ?? '')) as $bloque) {
                $lineas = array_filter(self::lineas($bloque), fn (string $l): bool => ! str_starts_with($l, trim(self::MARCA_ENLACE)));

                if (count($lineas) < 2) {
                    $errores["secciones.{$indice}.preguntas"] = 'legal.panel.editor.error_pregunta_sin_respuesta';
                }
            }

            if (trim((string) ($campos['condicionales'] ?? '')) !== ''
                && self::condicionales((string) $campos['condicionales']) === null) {
                $errores["secciones.{$indice}.condicionales"] = 'legal.panel.editor.error_condicionales';
            }
        }

        return $errores;
    }

    /** @param  array<int, mixed>  $parrafos */
    private static function unirParrafos(array $parrafos): string
    {
        return implode("\n\n", array_map('strval', $parrafos));
    }

    /** @return list<string> */
    private static function bloques(string $texto): array
    {
        $bloques = preg_split('/\R[ \t]*\R/u', trim(str_replace("\r\n", "\n", $texto))) ?: [];

        return array_values(array_filter(array_map('trim', $bloques), fn (string $b): bool => $b !== ''));
    }

    /** @return list<string> */
    private static function parrafos(string $texto): array
    {
        return array_map(
            fn (string $bloque): string => preg_replace('/\s*\R\s*/u', ' ', $bloque) ?? $bloque,
            self::bloques($texto),
        );
    }

    /** @return list<string> */
    private static function lineas(string $texto): array
    {
        $lineas = preg_split('/\R/u', $texto) ?: [];

        return array_values(array_filter(array_map('trim', $lineas), fn (string $l): bool => $l !== ''));
    }

    /** @return list<array{pregunta: string, respuesta: string, enlace?: string}> */
    private static function preguntas(string $texto): array
    {
        $preguntas = [];

        foreach (self::bloques($texto) as $bloque) {
            $lineas = self::lineas($bloque);
            $marca = trim(self::MARCA_ENLACE);
            $enlace = null;

            if ($lineas !== [] && str_starts_with(end($lineas), $marca)) {
                $enlace = trim(mb_substr(array_pop($lineas), mb_strlen($marca)));
            }

            if (count($lineas) >= 2) {
                $pregunta = ['pregunta' => array_shift($lineas), 'respuesta' => implode(' ', $lineas)];
                if ($enlace !== null && $enlace !== '') {
                    $pregunta['enlace'] = $enlace;
                }
                $preguntas[] = $pregunta;
            }
        }

        return $preguntas;
    }

    /** @return list<array{si: string, texto: string}>|null null si el texto no es la lista esperada */
    private static function condicionales(string $json): ?array
    {
        if (trim($json) === '') {
            return [];
        }

        $valor = json_decode($json, true);

        if (! is_array($valor) || ! array_is_list($valor)) {
            return null;
        }

        foreach ($valor as $condicional) {
            if (! is_array($condicional) || ! is_string($condicional['si'] ?? null) || ! is_string($condicional['texto'] ?? null)) {
                return null;
            }
        }

        return array_map(fn (array $c): array => ['si' => $c['si'], 'texto' => $c['texto']], $valor);
    }
}
