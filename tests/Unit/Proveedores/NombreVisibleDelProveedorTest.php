<?php

use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Proveedores\Contratos\NombreVisibleDelProveedor;
use Tests\TestCase;

/* ADR 0115: en un `tercero` las apps ven a la persona operadora que atiende, nunca a la titular. */

uses(TestCase::class);

function nvpSujeto(): NombreVisibleDelProveedor
{
    $titular = new DatosOperador(1, 7, 100, 'Persona Titular', 'aprobado');
    $atiende = new DatosOperador(2, 7, 200, 'Persona Operadora', 'aprobado');

    $lectura = Mockery::mock(LecturaProveedores::class);
    $lectura->shouldReceive('operador')->andReturnUsing(fn (int $id): ?DatosOperador => [1 => $titular, 2 => $atiende][$id] ?? null);
    $lectura->shouldReceive('operadoresDe')->andReturn([$titular, $atiende]);

    return new NombreVisibleDelProveedor($lectura);
}

it('en un tercero muestra al operador del equipo y, sin equipo, a uno que no sea el titular', function () {
    $tercero = new DatosProveedor(7, 100, 'tercero', 'Persona Titular', 'aprobado');

    expect(nvpSujeto()->de($tercero, 2))->toBe('Persona Operadora')
        ->and(nvpSujeto()->de($tercero))->toBe('Persona Operadora');
});

it('en los demás muestra el nombre de la ficha', function (string $tipo) {
    expect(nvpSujeto()->de(new DatosProveedor(7, 100, $tipo, 'Nombre de la ficha', 'aprobado'), 2))->toBe('Nombre de la ficha');
})->with(['independiente', 'propio']);

it('un tercero sin operadores no muestra el nombre de la persona titular', function () {
    $lectura = Mockery::mock(LecturaProveedores::class);
    $lectura->shouldReceive('operadoresDe')->andReturn([]);

    expect((new NombreVisibleDelProveedor($lectura))->de(new DatosProveedor(7, 100, 'tercero', 'Persona Titular', 'aprobado')))->toBe('Operador');
});
