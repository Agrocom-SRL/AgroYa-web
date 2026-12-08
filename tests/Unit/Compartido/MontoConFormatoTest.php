<?php

use App\Dominios\Compartido\Dominio\MontoDelServicio;

it('presenta el monto como moneda con miles y coma decimal, sin float', function (string $entrada, string $esperado) {
    expect(MontoDelServicio::conFormato($entrada))->toBe($esperado);
})->with([
    ['9187.50', 'Bs 9.187,50'],
    ['0', 'Bs 0,00'],
    ['999.999', 'Bs 1.000,00'],
    ['1234567.891', 'Bs 1.234.567,89'],
    ['-12.5', 'Bs -12,50'],
]);
