<?php

use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarOperadorRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorRequest;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Dominio\TipoDocumento;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecPersona;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RegistrarClienteRequest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * El documento de identidad de la persona solo puede ser el carnet (`ci`) en un registro o una edición nueva (ADR 0098), para
 * el cliente, el proveedor y el operador. Las personas ya guardadas con pasaporte o licencia se siguen leyendo.
 */

uses(TestCase::class);

test('las altas y ediciones nuevas aceptan solo el carnet', function () {
    expect(ReglasDeContacto::tiposDeDocumento())->toBe(['ci'])
        ->and(TipoDocumento::aceptadosEnAltas())->toBe(['ci'])
        // El enum conserva los tipos anteriores para leer lo guardado.
        ->and(TipoDocumento::tryFrom('pasaporte'))->toBe(TipoDocumento::Pasaporte);
});

test('el documento de la app (registro y edición de datos) rechaza pasaporte y licencia, y acepta ci', function (string $tipo, bool $pasa) {
    $validador = Validator::make(
        ['documento_identidad' => ['tipo' => $tipo, 'numero' => '7845123 SC']],
        ReglasDeContacto::reglasDocumentoDeIdentidad('documento_identidad', true),
    );

    expect($validador->errors()->has('documento_identidad.tipo'))->toBe(! $pasa);
})->with([
    'carnet' => ['ci', true],
    'pasaporte' => ['pasaporte', false],
    'licencia de conducir' => ['licencia_conducir', false],
]);

test('las altas del panel de cliente, proveedor y operador rechazan pasaporte y licencia', function (array $reglas) {
    foreach (['pasaporte', 'licencia_conducir'] as $tipo) {
        expect(Validator::make(['documento_tipo' => $tipo], ['documento_tipo' => $reglas['documento_tipo']])->errors()->has('documento_tipo'))->toBeTrue();
    }

    expect(Validator::make(['documento_tipo' => 'ci'], ['documento_tipo' => $reglas['documento_tipo']])->errors()->has('documento_tipo'))->toBeFalse();
})->with([
    'cliente' => [fn () => RegistrarClienteRequest::reglasDeRegistro()],
    'proveedor' => [fn () => RegistrarProveedorRequest::reglasDeRegistro()],
    'operador' => [fn () => RegistrarOperadorRequest::reglasDeRegistro()],
]);

test('el registro por celular del cliente y del proveedor responde 422 con pasaporte', function (string $ruta) {
    RateLimiter::for('registro-publico', fn () => Limit::none());

    $this->postJson($ruta, ['documento_identidad' => ['tipo' => 'pasaporte', 'numero' => 'AB12345']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('documento_identidad.tipo');

    $this->postJson($ruta, ['documento_identidad' => ['tipo' => 'ci', 'numero' => '7845123']])
        ->assertStatus(422)
        ->assertJsonMissingValidationErrors('documento_identidad.tipo');
})->with(['/api/clientes/registro-por-celular', '/api/proveedores/registro-por-celular']);

test('una persona guardada con pasaporte se sigue leyendo sin error', function () {
    Esquema::migrar(['create_sec_personas_table']);
    DB::table('sec_personas')->delete();

    // Fila guardada antes del ADR 0098: no se migra.
    $id = DB::table('sec_personas')->insertGetId(['nombres' => 'Rosa', 'apellidos' => 'Condori', 'documento_tipo' => 'pasaporte', 'documento_numero' => 'AB12345', 'created_at' => now(), 'updated_at' => now()]);

    expect(SecPersona::query()->findOrFail($id)->documento_tipo)->toBe(TipoDocumento::Pasaporte);
});
