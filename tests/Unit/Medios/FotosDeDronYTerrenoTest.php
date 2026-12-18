<?php

use App\Dominios\Compartido\Aplicacion\Medios\GeneradorDeDerivados;
use App\Dominios\Compartido\Aplicacion\Medios\LimiteDeMedios;
use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use App\Dominios\Flota\Infraestructura\Http\Requests\SubirFotoDeDronRequest;
use App\Dominios\Solicitudes\Aplicacion\GestionarFotosDeTerreno;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\SubirFotoDeTerrenoRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/*
 * Fotos del dron y del terreno con los formatos y el tope de los documentos (ADR 0070, enmienda del 2026-12-18):
 * JPG, PNG, WebP, HEIC, HEIF, AVIF y GIF, sin PDF, hasta `proveedores.documento_max_kb`. Lo que necesita libmagic o
 * Imagick con cada formato se omite si el host no lo tiene; corre completo en la imagen de Docker.
 */

uses(TestCase::class);

function fotoDeFixture(string $extension): UploadedFile
{
    return new UploadedFile(__DIR__.'/../../Fixtures/documentos/cedula.'.$extension, 'foto.'.$extension, null, null, true);
}

/** @return array<string, mixed> las reglas que falló el archivo (vacío si pasa). */
function fallasDeFoto(string $request, UploadedFile $archivo): array
{
    $validador = Validator::make(['archivo' => $archivo], (new $request)->rules());

    return $validador->fails() ? ($validador->failed()['archivo'] ?? []) : [];
}

function libmagicReconoce(string $extension, array $tipos): bool
{
    return in_array((new finfo(FILEINFO_MIME_TYPE))->file(__DIR__.'/../../Fixtures/documentos/cedula.'.$extension), $tipos, true);
}

dataset('requests de fotos', [
    'dron' => SubirFotoDeDronRequest::class,
    'terreno' => SubirFotoDeTerrenoRequest::class,
]);

test('las fotos usan las reglas de imagen de los documentos, sin PDF', function () {
    expect(FormatosDeDocumento::reglasDeFoto())->toBe(FormatosDeDocumento::reglas(soloImagen: true))
        ->and(FormatosDeDocumento::reglasDeFoto())->toContain('max:'.FormatosDeDocumento::maxKb())
        ->and(implode(',', FormatosDeDocumento::reglasDeFoto()))->not->toContain('pdf');
});

test('acepta JPG, PNG, WebP y GIF', function (string $request, string $extension) {
    expect(fallasDeFoto($request, fotoDeFixture($extension)))->toBe([]);
})->with('requests de fotos')->with(['jpg', 'png', 'webp', 'gif']);

test('acepta HEIC y AVIF cuando libmagic del host los reconoce', function (string $request, string $extension) {
    expect(fallasDeFoto($request, fotoDeFixture($extension)))->toBe([]);
})->with('requests de fotos')->with(['heic', 'avif'])->skip(
    fn () => ! libmagicReconoce('heic', ['image/heic', 'image/heif']) || ! libmagicReconoce('avif', ['image/avif']),
    'libmagic del host no reconoce HEIC o AVIF',
);

test('rechaza un PDF', function (string $request) {
    expect(fallasDeFoto($request, fotoDeFixture('pdf')))->toHaveKey('Mimes');
})->with('requests de fotos');

test('rechaza un archivo de más de 50 MB y admite uno de 1 MB', function (string $request) {
    expect(fallasDeFoto($request, UploadedFile::fake()->create('grande.jpg', 51201, 'image/jpeg')))->toHaveKey('Max')
        ->and(fallasDeFoto($request, UploadedFile::fake()->create('mediana.jpg', 1024, 'image/jpeg')))->not->toHaveKey('Max');
})->with('requests de fotos');

test('los límites informan los formatos y el tope de las fotos del dron y del terreno sin quitar las claves anteriores', function () {
    $resumen = app(LimiteDeMedios::class)->resumen();

    expect($resumen)->toHaveKeys(['por_subida', 'por_entidad', 'peso_maximo_kb', 'formatos_imagen', 'documentos', 'fotos_dron_y_terreno'])
        ->and($resumen['fotos_dron_y_terreno'])->toBe([
            'peso_maximo_kb' => 51200,
            'formatos_imagen' => FormatosDeDocumento::imagenes(),
        ])
        ->and($resumen['fotos_dron_y_terreno']['formatos_imagen'])->toEqualCanonicalizing(['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'avif', 'gif']);
});

test('JPG, PNG, WebP y GIF siempre tienen vista previa; HEIC, HEIF y AVIF solo si el servidor los convierte', function () {
    foreach (['a.jpg', 'a.jpeg', 'a.png', 'a.webp', 'a.gif'] as $ruta) {
        expect(GeneradorDeDerivados::conVistaPrevia($ruta))->toBeTrue();
    }

    foreach (['heic', 'heif', 'avif'] as $extension) {
        expect(GeneradorDeDerivados::conVistaPrevia("a.{$extension}"))->toBe(GeneradorDeDerivados::puedeTransformar($extension));
    }

    // Un PDF no llega como foto (lo rechaza `mimes`, prueba «rechaza un PDF»); su vista previa depende solo de Imagick.
    expect(GeneradorDeDerivados::conVistaPrevia('a.pdf'))->toBe(GeneradorDeDerivados::puedeTransformar('pdf'));
});

test('las URL de una foto del terreno traen los derivados o null si no hay vista previa', function () {
    $jpg = GestionarFotosDeTerreno::urls(7, 'terrenos/1/fotos/a.jpg');
    $heic = GestionarFotosDeTerreno::urls(7, 'terrenos/1/fotos/a.heic');

    expect($jpg['url_miniatura'])->toContain('variante=miniatura')
        ->and($jpg['url_media'])->toContain('variante=media')
        ->and($heic['url'])->toBeString();

    if (GeneradorDeDerivados::puedeTransformar('heic')) {
        expect($heic['url_miniatura'])->toContain('variante=miniatura');
    } else {
        expect($heic['url_miniatura'])->toBeNull()->and($heic['url_media'])->toBeNull();
    }
});

test('genera la miniatura y la media en WebP o JPG de HEIC, AVIF y del primer cuadro de un GIF', function (string $extension) {
    Storage::fake('local');
    $ruta = "drones/1/fotos/foto.{$extension}";
    Storage::disk('local')->put($ruta, (string) file_get_contents(__DIR__.'/../../Fixtures/documentos/cedula.'.$extension));

    $escritos = app(GeneradorDeDerivados::class)->generar($ruta);

    expect($escritos)->toHaveCount(2);
    foreach ($escritos as $derivado) {
        expect(pathinfo($derivado, PATHINFO_EXTENSION))->toBeIn(['webp', 'jpg']);
    }
})->with(['heic', 'avif', 'gif'])->skip(
    fn () => ! GeneradorDeDerivados::puedeTransformar('heic') || ! GeneradorDeDerivados::puedeTransformar('avif') || ! GeneradorDeDerivados::puedeTransformar('gif'),
    'el host no tiene Imagick con HEIC, AVIF y GIF',
);
