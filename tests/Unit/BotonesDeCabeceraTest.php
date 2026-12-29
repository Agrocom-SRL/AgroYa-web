<?php

/*
 * Regla de los botones de cabecera (pedido del dueño): «Volver» es el único transparente con borde; los demás van
 * rellenos, con el tono que la acción tiene en su fila, y su texto cumple AA en claro y en oscuro.
 */

$raiz = dirname(__DIR__, 2);

/** El selector de periodo de Métricas es un filtro, no una acción. */
const BOTONES_DE_CABECERA_QUE_SON_FILTRO = ["\$m['periodo']['dias'] === \$dias"];

/** @return list<string> las variantes transparentes que hay en las acciones de una cabecera */
function botonesDeCabeceraConBorde(string $blade): array
{
    $sinComentarios = (string) preg_replace('~\{\{--.*?--\}\}~s', '', $blade);
    preg_match_all('~<x-organisms\.page-header\b.*?</x-organisms\.page-header>~s', $sinComentarios, $cabeceras);
    $malas = [];
    foreach ($cabeceras[0] as $cabecera) {
        preg_match_all('~(?<![\w-]):?variant="([^"]*(?:outline|text)[^"]*)"~', $cabecera, $variantes);
        foreach ($variantes[1] as $variante) {
            if (array_filter(BOTONES_DE_CABECERA_QUE_SON_FILTRO, fn (string $filtro): bool => str_contains($variante, $filtro)) === []) {
                $malas[] = $variante;
            }
        }
    }

    return $malas;
}

test('en la cabecera de página solo «Volver» es transparente', function () use ($raiz) {
    $fallas = [];
    foreach (['app', 'resources/views'] as $carpeta) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$raiz/$carpeta", FilesystemIterator::SKIP_DOTS)) as $archivo) {
            if (str_ends_with($archivo->getFilename(), '.blade.php') && ($malas = botonesDeCabeceraConBorde((string) file_get_contents($archivo->getPathname()))) !== []) {
                $fallas[] = substr($archivo->getPathname(), strlen($raiz) + 1).': '.implode(', ', $malas);
            }
        }
    }

    expect($fallas)->toBe([]);
});

test('la guardiana ve un botón con borde en la cabecera y no uno fuera de ella', function () {
    $mala = '<x-organisms.page-header><x-slot:actions><x-atoms.button variant="danger-outline">X</x-atoms.button></x-slot:actions></x-organisms.page-header>';

    expect(botonesDeCabeceraConBorde($mala))->toBe(['danger-outline'])
        ->and(botonesDeCabeceraConBorde(str_replace('variant="danger-outline"', ':variant="$tono.\'-outline\'"', $mala)))->toHaveCount(1)
        ->and(botonesDeCabeceraConBorde(str_replace('danger-outline', 'danger', $mala)))->toBe([])
        ->and(botonesDeCabeceraConBorde('<x-atoms.button variant="outline">X</x-atoms.button>'))->toBe([]);
});

test('el texto de cada relleno de cabecera cumple AA', function (string $tema) use ($raiz) {
    $css = '';
    foreach (['primitives/base', 'primitives/brand', "semantic/theme-$tema"] as $archivo) {
        $css .= file_get_contents("$raiz/resources/css/tokens/$archivo.css");
    }
    preg_match_all('~(--[\w-]+):\s*([^;{}]+);~', (string) preg_replace('~/\*.*?\*/~s', '', $css), $pares);
    $tokens = array_combine($pares[1], array_map('trim', $pares[2]));

    $rgb = function (string $valor) use (&$rgb, $tokens): array {
        if (preg_match('~^var\((--[\w-]+)\)$~', $valor, $m) === 1) {
            return $rgb($tokens[$m[1]]);
        }
        if (preg_match('~^color-mix\(in srgb,\s*(var\([\w-]+\)) (\d+)%,\s*(var\([\w-]+\)) \d+%\)$~', $valor, $m) === 1) {
            [$a, $b, $p] = [$rgb($m[1]), $rgb($m[3]), $m[2] / 100];

            return array_map(fn (float $x, float $y): float => $x * $p + $y * (1 - $p), $a, $b);
        }

        return array_map(fn (string $par): float => (float) hexdec($par), str_split(ltrim($valor, '#'), 2));
    };
    $luz = function (array $color): float {
        [$r, $g, $b] = array_map(fn (float $c): float => $c / 255 <= 0.03928 ? $c / 255 / 12.92 : (($c / 255 + 0.055) / 1.055) ** 2.4, $color);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    };

    $blanco = '--ag-color-gray-0';
    $pares = ['primary' => ['--ag-color-primary', '--ag-color-primary-contrast'], 'neutral' => ['--ag-color-gray-700', $blanco]];
    foreach (['info', 'success', 'warning', 'alert', 'danger', 'distintivo-1'] as $tono) {
        $pares[$tono] = ["--ag-color-$tono-contrast-fill", $blanco];
    }

    foreach ($pares as $tono => [$fondo, $texto]) {
        $luces = [$luz($rgb($tokens[$fondo])), $luz($rgb($tokens[$texto]))];
        expect((max($luces) + 0.05) / (min($luces) + 0.05))->toBeGreaterThanOrEqual(4.5, "$tono en $tema");
    }
})->with(['light', 'dark']);

test('atender un reclamo o un ticket va en ámbar en la cabecera', function (string $vista) use ($raiz) {
    expect(file_get_contents("$raiz/app/Dominios/$vista"))->toContain('variant="warning" icon="assignment_ind"');
})->with([
    'Reclamos/Infraestructura/Http/Views/pages/reclamos/show.blade.php',
    'Soporte/Infraestructura/Http/Views/pages/soporte/show.blade.php',
]);
