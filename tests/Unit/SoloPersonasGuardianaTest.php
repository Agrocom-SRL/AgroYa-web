<?php

/*
 * ADR 0115, guardiana: ni la API, ni el panel, ni los textos vuelven a pedir o mostrar empresa, razón social o NIT como
 * dato de un usuario. Las excepciones son los datos de la titular, lo legal y el soporte.
 */

/** Rutas que hablan de la titular (o de textos legales y de soporte, que van aparte). */
const SPG_EXCEPCIONES = '#(Dominios/(Legal|Soporte|Indicadores)/|Organizacion|organizacion|DatosPublicosDeLaEmpresa|SecDatosEmpresa|LimpiarBaseCommand|RedactarBitacora|SeguridadServiceProvider|LegalController|lang/es/(legal|soporte|indicadores|seguridad|sitio|ui|permisos|configuracion)\.php)#';

/** @return list<string> */
function spgArchivos(string ...$carpetas): array
{
    $archivos = [];
    foreach ($carpetas as $carpeta) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2)."/{$carpeta}", FilesystemIterator::SKIP_DOTS)) as $archivo) {
            if ($archivo->getExtension() === 'php' && ! preg_match(SPG_EXCEPCIONES, $archivo->getPathname())) {
                $archivos[] = $archivo->getPathname();
            }
        }
    }

    return $archivos;
}

/** @return list<string> «archivo:línea» de lo que coincide fuera de los comentarios. */
function spgHallazgos(string $patron, array $archivos): array
{
    $hallazgos = [];
    foreach ($archivos as $archivo) {
        foreach (file($archivo) as $numero => $linea) {
            if (! preg_match('#^\s*(\*|//|/\*|\{\{--)#', $linea) && preg_match($patron, $linea)) {
                $hallazgos[] = basename($archivo).':'.($numero + 1).' '.trim($linea);
            }
        }
    }

    return $hallazgos;
}

it('el código no lee ni escribe campos de empresa de un usuario', function () {
    expect(spgHallazgos('/razon_social|razonSocial|documento_fiscal|documentoFiscal|disponibilidad_empresa|->empresa\b|\'empresa\'\s*=>|name="empresa"/', spgArchivos('app')))->toBe([]);
});

it('ningún texto visible habla de empresa, razón social ni NIT del usuario', function () {
    expect(spgHallazgos('/=>\s*.*(\bempresas?\b|raz[oó]n social|documento fiscal|\bNIT\b)/iu', spgArchivos('lang/es')))->toBe([]);
});

it('el contrato de la API no tiene campos de empresa de un usuario', function () {
    $contrato = (string) file_get_contents(dirname(__DIR__, 2).'/docs/api/openapi.yaml');

    expect($contrato)->not->toMatch('/^\s+(documento_fiscal|razon_social|disponibilidad_empresa|empresa):\s*$/m');
});
