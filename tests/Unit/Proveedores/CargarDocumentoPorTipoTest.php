<?php

use App\Dominios\Verificacion\Infraestructura\Http\Requests\CargarDocumentoRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Los tipos que acepta la carga de un documento del proveedor (ADR 0054): la selfie y las dos caras de la
 * cédula. La licencia y el código anterior de la cédula ya no se aceptan. Solo se valida formato y tamaño:
 * el servidor no puede probar que la selfie vino de la cámara. Imágenes amplias y PDF para la cédula, solo
 * imagen para la selfie (ADR 0070; el detalle por formato está en `tests/Unit/Medios/FormatosDeDocumentoTest.php`).
 */

function validarCargaDeDocumento(string $tipo, ?UploadedFile $archivo = null): bool
{
    $datos = ['tipo' => $tipo, 'archivo' => $archivo ?? UploadedFile::fake()->image('foto.jpg')];

    // Las reglas dependen del tipo (la selfie es solo imagen): se evalúan sobre una petición con esos datos.
    return Validator::make($datos, CargarDocumentoRequest::create('/', 'POST', ['tipo' => $tipo])->rules())->passes();
}

test('se acepta la carga de cada uno de los tres tipos', function (string $tipo) {
    expect(validarCargaDeDocumento($tipo))->toBeTrue();
})->with(['selfie', 'cedula_anverso', 'cedula_reverso']);

test('la licencia de conducir y el código anterior de la cédula se rechazan', function (string $tipo) {
    expect(validarCargaDeDocumento($tipo))->toBeFalse();
})->with(['licencia_conducir', 'cedula_identidad', 'identidad', 'licencia_operador']);

test('la selfie es solo imagen: un PDF se rechaza, pero la cédula sí lo acepta', function () {
    $pdf = fn (): UploadedFile => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf');

    expect(validarCargaDeDocumento('selfie', $pdf()))->toBeFalse()
        ->and(validarCargaDeDocumento('cedula_anverso', $pdf()))->toBeTrue()
        ->and(validarCargaDeDocumento('cedula_reverso', $pdf()))->toBeTrue();
});

test('un archivo que no es imagen ni PDF se rechaza', function () {
    expect(validarCargaDeDocumento('cedula_anverso', UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')))->toBeFalse();
});
