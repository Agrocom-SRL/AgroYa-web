<?php

/*
 * Compuerta de plurales. Una clave escrita en formato de elección
 * (`{1} :cantidad campo|[2,*] :cantidad campos`) solo se resuelve con
 * `trans_choice()`. Pedida con `__()`, `trans()` o `@lang()` Laravel devuelve
 * la cadena tal cual y la persona lee «{1} 4 campo|[2,*] 4 campos» en la
 * pantalla: no da error, así que se atrapa aquí.
 */

$raizProyecto = dirname(__DIR__, 2);

/**
 * @param  array<array-key, mixed>  $catalogo
 * @return list<string> claves cuyo texto está en formato de elección
 */
function clavesConFormatoDeEleccion(array $catalogo, string $prefijo): array
{
    $claves = [];

    foreach ($catalogo as $clave => $valor) {
        $ruta = "{$prefijo}.{$clave}";

        if (is_array($valor)) {
            $claves = [...$claves, ...clavesConFormatoDeEleccion($valor, $ruta)];
        } elseif (is_string($valor) && preg_match('/^\s*(\{\d+\}|\[\d+,(\d+|\*)\])/', $valor) === 1) {
            $claves[] = $ruta;
        }
    }

    return $claves;
}

test('una clave en formato de elección se pide con trans_choice, nunca con __()', function () use ($raizProyecto): void {
    $plurales = [];

    foreach (glob("{$raizProyecto}/lang/es/*.php") ?: [] as $archivo) {
        $plurales = [...$plurales, ...clavesConFormatoDeEleccion(require $archivo, basename($archivo, '.php'))];
    }

    expect($plurales)->not->toBeEmpty();

    $mapa = array_flip($plurales);
    $infracciones = [];
    $carpetas = ["{$raizProyecto}/app", "{$raizProyecto}/resources/views"];

    foreach ($carpetas as $carpeta) {
        $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS));

        foreach ($archivos as $archivo) {
            if (! $archivo->isFile() || $archivo->getExtension() !== 'php') {
                continue;
            }

            $contenido = (string) file_get_contents($archivo->getPathname());

            if (preg_match_all('/(?<![A-Za-z_>:])(__|trans|@lang|Texto::de)\(\s*[\'"]([A-Za-z0-9_.\-]+)[\'"]/', $contenido, $usos, PREG_SET_ORDER) === 0) {
                continue;
            }

            foreach ($usos as $uso) {
                if (isset($mapa[$uso[2]])) {
                    $infracciones[] = str_replace("{$raizProyecto}/", '', $archivo->getPathname()).": {$uso[1]}('{$uso[2]}')";
                }
            }
        }
    }

    expect($infracciones)->toBe([]);
});
