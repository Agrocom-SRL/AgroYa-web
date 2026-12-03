<?php

use App\Dominios\Proveedores\Infraestructura\Http\Requests\CargarDocumentoRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Los tipos que acepta la carga de un documento del proveedor (ADR 0054): la selfie y las dos caras de la
 * cédula. La licencia y el código anterior de la cédula ya no se aceptan. Solo se valida tipo y tamaño de la
 * imagen: el servidor no puede probar que la selfie vino de la cámara.
 */

function validarCargaDeDocumento(string $tipo, ?UploadedFile $archivo = null): bool
{
    $datos = ['tipo' => $tipo, 'archivo' => $archivo ?? UploadedFile::fake()->image('foto.jpg')];

    return Validator::make($datos, (new CargarDocumentoRequest)->rules())->passes();
}

test('se acepta la carga de cada uno de los tres tipos', function (string $tipo) {
    expect(validarCargaDeDocumento($tipo))->toBeTrue();
})->with(['selfie', 'cedula_anverso', 'cedula_reverso']);

test('la licencia de conducir y el código anterior de la cédula se rechazan', function (string $tipo) {
    expect(validarCargaDeDocumento($tipo))->toBeFalse();
})->with(['licencia_conducir', 'cedula_identidad', 'identidad', 'licencia_operador']);

test('solo se aceptan imágenes: un PDF se rechaza aunque el tipo sea válido', function () {
    expect(validarCargaDeDocumento('selfie', UploadedFile::fake()->create('selfie.pdf', 10, 'application/pdf')))->toBeFalse();
});
