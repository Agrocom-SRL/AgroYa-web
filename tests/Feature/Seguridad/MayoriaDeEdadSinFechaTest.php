<?php

use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarOperadorRequest;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorRequest;
use App\Dominios\Seguridad\Contratos\ReglasDeContacto;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RegistrarClienteRequest;
use Illuminate\Support\Facades\Validator;

/*
 * ADR 0075: la mayoría de edad se acredita con la casilla `mayor_de_edad`; ninguna regla pide ni guarda la fecha de
 * nacimiento, y si una app vieja la envía se ignora sin error.
 */

it('ningún registro tiene reglas para la fecha de nacimiento', function () {
    expect(RegistrarOperadorRequest::reglasDeRegistro())->not->toHaveKey('fecha_nacimiento')
        ->and(RegistrarProveedorRequest::reglasDeRegistro())->not->toHaveKey('fecha_nacimiento')
        ->and(RegistrarClienteRequest::reglasDeRegistro())->not->toHaveKey('fecha_nacimiento');
});

it('el registro de operador exige la casilla de mayoría de edad', function (array $cuerpo, bool $valido) {
    $reglas = ['mayor_de_edad' => (new RegistrarOperadorRequest)->rules()['mayor_de_edad']];

    expect(Validator::make($cuerpo, $reglas)->passes())->toBe($valido);
})->with([
    'ausente' => [[], false],
    'falsa' => [['mayor_de_edad' => false], false],
    'marcada' => [['mayor_de_edad' => true], true],
]);

it('el autorregistro de cliente y proveedor exige la casilla', function () {
    foreach ([TipoCuenta::Cliente, TipoCuenta::Proveedor] as $tipo) {
        expect(ReglasDeContacto::reglasDeAutorregistro($tipo)['mayor_de_edad'])->toBe(['required', 'accepted']);
    }
});

it('una fecha de nacimiento enviada por una app vieja no pasa a los datos validados', function () {
    $reglas = ['mayor_de_edad' => (new RegistrarOperadorRequest)->rules()['mayor_de_edad']];
    $validados = Validator::make(['mayor_de_edad' => true, 'fecha_nacimiento' => '1990-01-01'], $reglas)->validated();

    expect($validados)->toBe(['mayor_de_edad' => true]);
});
