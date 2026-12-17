<?php

use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorPorCelularRequest;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RegistrarClientePorCelularRequest;
use Tests\Soporte\ContratoOpenApi;

/*
 * Los registros públicos por contacto verificado (ADR 0087) aceptan campos
 * opcionales que la app solo conoce por el contrato: si el request valida un
 * campo que `docs/api/openapi.yaml` no documenta, la app no lo puede enviar.
 * Cada campo de las reglas del request tiene que estar en el cuerpo
 * documentado de su operación.
 */

dataset('registros por contacto', [
    'cliente' => ['registrarClientePorCelular', fn (): array => (new RegistrarClientePorCelularRequest)->rules()],
    'proveedor' => ['registrarProveedorPorCelular', fn (): array => (new RegistrarProveedorPorCelularRequest)->rules()],
]);

test('el contrato documenta cada campo que valida el registro', function (string $operationId, Closure $reglas) {
    $contrato = new ContratoOpenApi;
    $operacion = $contrato->operaciones()[$operationId] ?? null;
    expect($operacion)->not->toBeNull();

    $esquema = $contrato->esquemaDePeticion($operacion['operacion']);
    $documentados = array_keys($esquema['properties'] ?? []);

    // `documento_identidad.numero` se documenta dentro del objeto `documento_identidad`.
    $validados = array_values(array_unique(array_map(static fn (string $campo): string => explode('.', $campo)[0], array_keys($reglas()))));

    expect(array_values(array_diff($validados, $documentados)))->toBe([]);
})->with('registros por contacto');
