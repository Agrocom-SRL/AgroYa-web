<?php

/*
 * El organismo `carga-documentos` arma sus textos con un prefijo de idioma que le pasa cada pantalla
 * (`proveedores.documentos.carga`, `flota.fotos.carga`…). La clave se compone en tiempo de ejecución, así que
 * `ClavesDeIdiomaTest` no la ve: si a un prefijo le falta un texto, la persona lee la clave cruda en la fila.
 */

$raizProyecto = dirname(__DIR__, 2);

/**
 * @param  array<array-key, mixed>  $catalogo
 * @return array<string, array<array-key, mixed>> los grupos de textos del cargador, por su ruta.
 */
function gruposDelCargador(array $catalogo, string $ruta): array
{
    $grupos = array_key_exists('subido_reemplazo', $catalogo) ? [$ruta => $catalogo] : [];

    foreach ($catalogo as $clave => $valor) {
        if (is_array($valor)) {
            $grupos += gruposDelCargador($valor, "{$ruta}.{$clave}");
        }
    }

    return $grupos;
}

test('todo grupo de textos del cargador de documentos trae las claves que el organismo pide', function () use ($raizProyecto): void {
    $vista = (string) file_get_contents("{$raizProyecto}/resources/views/components/organisms/carga-documentos.blade.php");

    expect(preg_match('/\$textos = collect\(\[([^\]]+)\]\)/', $vista, $lista))->toBe(1);
    preg_match_all("/'([a-z_]+)'/", $lista[1], $pedidas);
    $pedidas = [...$pedidas[1], 'peso_excedido'];

    $grupos = [];
    foreach (glob("{$raizProyecto}/lang/es/*.php") ?: [] as $archivo) {
        $grupos += gruposDelCargador(require $archivo, basename($archivo, '.php'));
    }

    expect($grupos)->not->toBeEmpty();

    $faltan = [];
    foreach ($grupos as $ruta => $textos) {
        foreach (array_diff($pedidas, array_keys($textos)) as $clave) {
            $faltan[] = "{$ruta}.{$clave}";
        }
    }

    expect($faltan)->toBe([]);
});
