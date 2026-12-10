<?php

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\ArchivoDeMedio;
use App\Dominios\Compartido\Aplicacion\Medios\GeneradorDeDerivados;
use App\Dominios\Compartido\Aplicacion\Medios\LimiteDeMedios;
use App\Dominios\Compartido\Dominio\FormatosDeDocumento;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/*
 * Formatos amplios y PDF en los documentos de identidad (ADR 0070): validación por contenido, derivados de cada
 * formato (HEIC, HEIF, AVIF, GIF, PDF por Imagick; JPG, PNG, WebP por GD), limpieza de EXIF y degradación sin
 * Imagick. Los fixtures (tests/Fixtures/documentos/cedula.*) pesan menos de 1 KB cada uno.
 *
 * Lo que necesita Imagick o la detección de tipo de libmagic de cada formato se OMITE si el host no lo tiene
 * (`skip` condicionado a la extensión); corre completo en la imagen de Docker, que sí trae Imagick con libheif,
 * libavif y Ghostscript.
 */

uses(TestCase::class);

beforeEach(function () {
    Storage::fake('local');
});

function rutaDeFixtureDocumento(string $extension): string
{
    return __DIR__.'/../../Fixtures/documentos/cedula.'.$extension;
}

function documentoSubido(string $extension, ?string $nombre = null): UploadedFile
{
    return new UploadedFile(rutaDeFixtureDocumento($extension), $nombre ?? 'cedula.'.$extension, null, null, true);
}

/** Un archivo subido de verdad (el contenido se detecta con finfo; `UploadedFile::fake()` lo deduce del nombre). */
function documentoConContenido(string $nombre, string $contenido): UploadedFile
{
    $ruta = (string) tempnam(sys_get_temp_dir(), 'doc-');
    file_put_contents($ruta, $contenido);

    return new UploadedFile($ruta, $nombre, null, null, true);
}

function sinImagickPara(string $extension): bool
{
    return ! GeneradorDeDerivados::puedeTransformar($extension);
}

/** Lo que libmagic del host dice del fixture: algunas versiones viejas no reconocen HEIC ni AVIF. */
function tipoDetectadoDe(string $extension): ?string
{
    return (new finfo(FILEINFO_MIME_TYPE))->file(rutaDeFixtureDocumento($extension)) ?: null;
}

function documentoValido(UploadedFile $archivo, bool $soloImagen): bool
{
    return ! Validator::make(['archivo' => $archivo], ['archivo' => FormatosDeDocumento::reglas($soloImagen)])->fails();
}

test('la configuración admite imágenes amplias y PDF, y la selfie no admite PDF', function () {
    expect(FormatosDeDocumento::documentos())->toEqualCanonicalizing(['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'avif', 'gif', 'pdf'])
        ->and(FormatosDeDocumento::imagenes())->toEqualCanonicalizing(['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'avif', 'gif'])
        ->and(FormatosDeDocumento::de('selfie'))->not->toContain('pdf')
        ->and(FormatosDeDocumento::de('cedula_anverso'))->toContain('pdf')
        ->and(FormatosDeDocumento::maxKb())->toBe(51200);
});

test('valida el contenido real de cada formato aceptado', function (string $extension) {
    expect(documentoValido(documentoSubido($extension), false))->toBeTrue();
})->with(['jpg', 'png', 'webp', 'gif', 'pdf']);

test('valida HEIC, HEIF y AVIF por su contenido cuando libmagic del host los reconoce', function (string $extension) {
    expect(documentoValido(documentoSubido($extension), false))->toBeTrue()
        ->and(documentoValido(documentoSubido($extension), true))->toBeTrue();
})->with(['heic', 'heif', 'avif'])->skip(
    fn () => ! in_array(tipoDetectadoDe('heic'), ['image/heic', 'image/heif'], true) || tipoDetectadoDe('avif') !== 'image/avif',
    'libmagic del host no reconoce HEIC o AVIF',
);

test('la selfie no acepta PDF pero el resto de documentos sí', function () {
    expect(documentoValido(documentoSubido('pdf'), true))->toBeFalse()
        ->and(documentoValido(documentoSubido('pdf'), false))->toBeTrue()
        ->and(documentoValido(documentoSubido('jpg'), true))->toBeTrue();
});

test('un archivo disfrazado con extensión de imagen se rechaza aunque diga ser JPG', function () {
    $falso = documentoConContenido('cedula.jpg', "MZ\x90\x00<?php system(\$_GET['x']); ?>");
    $script = documentoConContenido('cedula.pdf', '<script>alert(1)</script>');

    expect(documentoValido($falso, false))->toBeFalse()
        ->and(documentoValido($script, false))->toBeFalse();
});

test('un archivo pasa del tope por archivo si pesa más de lo configurado', function () {
    config(['proveedores.documento_max_kb' => 2]);

    $grande = documentoConContenido('cedula.png', file_get_contents(rutaDeFixtureDocumento('png')).str_repeat("\0", 4096));

    expect(documentoValido($grande, false))->toBeFalse()
        ->and(documentoValido(documentoSubido('png'), false))->toBeTrue();
});

test('los límites de medios exponen los formatos y el tope de los documentos para las apps', function () {
    $resumen = app(LimiteDeMedios::class)->resumen();

    expect($resumen['documentos'])->toMatchArray(['peso_maximo_kb' => 51200, 'una_por_peticion' => true])
        ->and($resumen['documentos']['formatos_documento'])->toContain('pdf', 'heic', 'avif')
        ->and($resumen['documentos']['formatos_imagen'])->not->toContain('pdf');
});

test('guardar nombra el archivo por su contenido real, nunca por el nombre subido', function (string $extension) {
    $ruta = app(AlmacenDeMedios::class)->guardar(documentoSubido($extension, 'carnet-de-Juan.'.$extension), 'proveedores/1/documentos');

    expect($ruta)->toMatch('#^proveedores/1/documentos/[0-9a-f]{32}\.'.$extension.'$#')
        ->and($ruta)->not->toContain('Juan');
})->with(['jpg', 'png', 'webp', 'gif', 'pdf']);

test('genera miniatura y tamaño medio en WebP o JPEG de cada formato que este servidor sabe leer', function (string $extension) {
    if (sinImagickPara($extension)) {
        $this->markTestSkipped("Este host no puede leer {$extension} (falta Imagick o su soporte): se prueba en la imagen de Docker.");
    }

    $almacen = app(AlmacenDeMedios::class);
    Storage::disk('local')->put("proveedores/1/documentos/doc.{$extension}", (string) file_get_contents(rutaDeFixtureDocumento($extension)));

    $escritos = app(GeneradorDeDerivados::class)->generar("proveedores/1/documentos/doc.{$extension}");

    // Imagick puede estar pero con una política (p. ej. la de Ubuntu bloquea PDF) o sin Ghostscript: se omite, no falla.
    if ($escritos === [] && in_array($extension, ['gif', 'heic', 'heif', 'avif', 'pdf'], true)) {
        $this->markTestSkipped("Este host tiene Imagick pero no pudo procesar {$extension} (política de ImageMagick o delegado ausente): se prueba en la imagen de Docker.");
    }

    $miniatura = $almacen->derivado("proveedores/1/documentos/doc.{$extension}", VarianteDeMedio::Miniatura);
    $media = $almacen->derivado("proveedores/1/documentos/doc.{$extension}", VarianteDeMedio::Media);

    expect($escritos)->toHaveCount(2)
        ->and($miniatura)->not->toBeNull()->and($media)->not->toBeNull();

    foreach ([$miniatura, $media] as $derivado) {
        $bytes = (string) Storage::disk('local')->get($derivado);
        // Un derivado es siempre una imagen que cualquier navegador abre: WebP (RIFF....WEBP) o JPEG.
        expect(str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' || str_starts_with($bytes, "\xFF\xD8"))->toBeTrue();
    }

    // El original queda intacto.
    expect($almacen->peso("proveedores/1/documentos/doc.{$extension}"))->toBe(filesize(rutaDeFixtureDocumento($extension)));
})->with(['jpg', 'png', 'webp', 'gif', 'heic', 'heif', 'avif', 'pdf']);

test('sin Imagick o sin el formato, el archivo se guarda sin derivados y sin error', function (string $extension) {
    Storage::disk('local')->put("proveedores/1/documentos/doc.{$extension}", (string) file_get_contents(rutaDeFixtureDocumento($extension)));

    $escritos = app(GeneradorDeDerivados::class)->generar("proveedores/1/documentos/doc.{$extension}");

    expect($escritos)->toBe([])
        ->and(app(AlmacenDeMedios::class)->existe("proveedores/1/documentos/doc.{$extension}"))->toBeTrue();
})->with(['heic', 'heif', 'avif', 'pdf'])->skip(
    fn () => GeneradorDeDerivados::imagickDisponible(),
    'este host tiene Imagick: la degradación se prueba donde no está',
);

test('un HEIC, AVIF o PDF dañado se omite sin error aunque Imagick esté', function (string $extension) {
    Storage::disk('local')->put("proveedores/1/documentos/roto.{$extension}", 'esto no es '.$extension.str_repeat('x', 64));

    expect(app(GeneradorDeDerivados::class)->generar("proveedores/1/documentos/roto.{$extension}"))->toBe([])
        ->and(app(AlmacenDeMedios::class)->existe("proveedores/1/documentos/roto.{$extension}"))->toBeTrue();
})->with(['heic', 'avif', 'pdf', 'gif']);

test('un PDF de varias páginas genera la miniatura de la primera página', function () {
    $almacen = app(AlmacenDeMedios::class);
    Storage::disk('local')->put('proveedores/1/documentos/doc.pdf', (string) file_get_contents(rutaDeFixtureDocumento('pdf')));

    if (app(GeneradorDeDerivados::class)->generar('proveedores/1/documentos/doc.pdf') === []) {
        $this->markTestSkipped('Este host no puede rasterizar PDF (política de ImageMagick o falta Ghostscript): se prueba en la imagen de Docker.');
    }

    $miniatura = (string) Storage::disk('local')->get((string) $almacen->derivado('proveedores/1/documentos/doc.pdf', VarianteDeMedio::Miniatura));
    $pixel = imagecolorsforindex($imagen = imagecreatefromstring($miniatura), imagecolorat($imagen, (int) (imagesx($imagen) / 2), (int) (imagesy($imagen) / 2)));

    // La primera página es verde y la segunda roja.
    expect($pixel['green'])->toBeGreaterThan($pixel['red']);
})->skip(fn () => sinImagickPara('pdf'), 'Imagick o Ghostscript no están en este host');

test('el derivado de una foto no conserva el EXIF ni la ubicación, pero el original sí', function () {
    $imagen = imagecreatetruecolor(64, 48);
    ob_start();
    imagejpeg($imagen, null, 80);
    $jpeg = (string) ob_get_clean();
    $conGps = jpegConExifConGps($jpeg);

    Storage::disk('local')->put('proveedores/1/documentos/gps.jpg', $conGps);
    expect(@exif_read_data('data://image/jpeg;base64,'.base64_encode($conGps), 'GPS', true)['GPS']['GPSLatitudeRef'] ?? null)->toBe('S');

    app(GeneradorDeDerivados::class)->generar('proveedores/1/documentos/gps.jpg');

    foreach ([VarianteDeMedio::Miniatura, VarianteDeMedio::Media] as $variante) {
        $derivado = (string) Storage::disk('local')->get((string) app(AlmacenDeMedios::class)->derivado('proveedores/1/documentos/gps.jpg', $variante));

        expect(str_contains($derivado, 'Exif'))->toBeFalse()
            ->and(str_contains($derivado, 'GPS'))->toBeFalse();
    }

    expect(Storage::disk('local')->get('proveedores/1/documentos/gps.jpg'))->toBe($conGps);
})->skip(fn () => ! function_exists('exif_read_data'), 'sin la extensión exif');

test('la ficha de un archivo sin vista previa lo dice en lugar de apuntar a una imagen que el navegador no abre', function () {
    $almacen = app(AlmacenDeMedios::class);
    Storage::disk('local')->put('proveedores/1/documentos/a.heic', (string) file_get_contents(rutaDeFixtureDocumento('heic')));
    Storage::disk('local')->put('proveedores/1/documentos/b.pdf', (string) file_get_contents(rutaDeFixtureDocumento('pdf')));
    Storage::disk('local')->put('proveedores/1/documentos/c.jpg', (string) file_get_contents(rutaDeFixtureDocumento('jpg')));
    $url = fn (VarianteDeMedio $variante): string => "/x?v={$variante->value}";

    $heic = ArchivoDeMedio::de('proveedores/1/documentos/a.heic', null, 'Cédula', 'image/heic', null, $url)->aArray();
    $pdf = ArchivoDeMedio::de('proveedores/1/documentos/b.pdf', null, 'Cédula', 'application/pdf', null, $url)->aArray();
    $jpg = ArchivoDeMedio::de('proveedores/1/documentos/c.jpg', null, 'Cédula', 'image/jpeg', null, $url)->aArray();

    expect($heic)->toMatchArray(['tipo' => 'imagen', 'tiene_vista_previa' => false, 'url_miniatura' => null, 'url_media' => null, 'url_original' => '/x?v=original'])
        ->and($pdf)->toMatchArray(['tipo' => 'pdf', 'tiene_vista_previa' => false, 'url_miniatura' => null])
        ->and($jpg)->toMatchArray(['tipo' => 'imagen', 'tiene_vista_previa' => true, 'url_miniatura' => '/x?v=miniatura']);

    // Con el derivado generado, el PDF y el HEIC pasan a tener vista previa.
    Storage::disk('local')->put('proveedores/1/documentos/b.miniatura.webp', 'x');
    Storage::disk('local')->put('proveedores/1/documentos/a.miniatura.webp', 'x');

    expect(ArchivoDeMedio::de('proveedores/1/documentos/b.pdf', null, 'Cédula', 'application/pdf', null, $url)->aArray())->toMatchArray(['tiene_vista_previa' => true, 'url_miniatura' => '/x?v=miniatura'])
        ->and(ArchivoDeMedio::de('proveedores/1/documentos/a.heic', null, 'Cédula', 'image/heic', null, $url)->aArray())->toMatchArray(['tiene_vista_previa' => true]);
    expect($almacen)->toBeInstanceOf(AlmacenDeMedios::class);
});

/** Inserta un segmento APP1 EXIF con GPS (latitud sur) tras el SOI de un JPEG. */
function jpegConExifConGps(string $jpeg): string
{
    // TIFF: encabezado (8) | IFD0 de 1 entrada que apunta al IFD de GPS (en 26) | IFD de GPS de 2 entradas | racionales (en 56).
    $ifd0 = pack('v', 1).pack('vvVV', 0x8825, 4, 1, 26).pack('V', 0);
    $ifdGps = pack('v', 2)
        .pack('vvVa4', 0x0001, 2, 2, "S\0\0\0")
        .pack('vvVV', 0x0002, 5, 3, 56)
        .pack('V', 0);
    $racionales = pack('V6', 17, 1, 30, 1, 0, 1);
    $app1 = "Exif\0\0".'II'.pack('vV', 42, 8).$ifd0.$ifdGps.$racionales;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
}
