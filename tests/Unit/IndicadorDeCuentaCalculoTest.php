<?php

use App\Dominios\Indicadores\Contratos\CalificacionRecibida;
use App\Dominios\Indicadores\Contratos\HechoDeRiesgo;
use App\Dominios\Indicadores\Dominio\Calculo;

/* La fórmula del indicador de color (ADR 0111): tramos, bordes y reglas de conteo. */

function calculoDeIndicador(): Calculo
{
    return new Calculo(require dirname(__DIR__, 2).'/config/indicadores.php');
}

function hechoDePrueba(string $tipo, int $trabajo, string $contraparte, ?int $puntos = null, string $fecha = '2027-03-01'): HechoDeRiesgo
{
    return new HechoDeRiesgo($tipo, new DateTimeImmutable($fecha), $trabajo, $contraparte, $puntos);
}

function calificacionDePrueba(int $estrellas, int $trabajo, string $contraparte): CalificacionRecibida
{
    return new CalificacionRecibida($estrellas, $trabajo, $contraparte, new DateTimeImmutable('2027-03-01'));
}

test('los puntos de riesgo llevan a su posición y nivel', function (int $puntos, int $posicion, string $nivel) {
    $hoy = new DateTimeImmutable('2027-04-01');

    expect(calculoDeIndicador()->resultado($puntos, $hoy, $hoy->modify('-1 year'), $hoy))
        ->toBe(['posicion' => $posicion, 'nivel' => $nivel]);
})->with([
    'sin puntos' => [0, 0, 'activo'],
    'uno' => [1, -10, 'leve'],
    'dos' => [2, -25, 'atencion'],
    'tres' => [3, -38, 'atencion'],
    'cuatro' => [4, -50, 'observacion'],
    'seis' => [6, -67, 'observacion'],
    'siete' => [7, -75, 'bloquear'],
    'diez' => [10, -100, 'bloquear'],
    'muchos' => [40, -100, 'bloquear'],
]);

test('la inactividad avanza por tramos', function (int $dias, int $posicion, string $nivel) {
    $hoy = new DateTimeImmutable('2027-04-01');

    expect(calculoDeIndicador()->resultado(0, $hoy->modify("-{$dias} days"), $hoy->modify('-3 years'), $hoy))
        ->toBe(['posicion' => $posicion, 'nivel' => $nivel]);
})->with([
    [30, 0, 'activo'], [31, 10, 'poco_uso'], [90, 40, 'poco_uso'], [91, 41, 'uso_escaso'], [365, 99, 'uso_escaso'], [366, 100, 'sin_actividad'],
]);

test('quien solo se registró queda 30 días en lechuga claro y después en blanco', function () {
    $hoy = new DateTimeImmutable('2027-04-01');

    expect(calculoDeIndicador()->resultado(0, null, $hoy->modify('-30 days'), $hoy))->toBe(['posicion' => 15, 'nivel' => 'nuevo'])
        ->and(calculoDeIndicador()->resultado(0, $hoy->modify('-31 days'), $hoy->modify('-31 days'), $hoy))->toBe(['posicion' => 100, 'nivel' => 'sin_actividad']);
});

test('el riesgo manda sobre la inactividad y el veto sobre todo', function () {
    $hoy = new DateTimeImmutable('2027-04-01');
    $viejo = $hoy->modify('-3 years');

    expect(calculoDeIndicador()->resultado(1, null, $viejo, $hoy))->toBe(['posicion' => -10, 'nivel' => 'leve'])
        ->and(calculoDeIndicador()->resultado(0, $hoy, $viejo, $hoy, true))->toBe(['posicion' => -100, 'nivel' => 'vetado']);
});

test('un trabajo cuenta una vez, con la señal mayor, y la misma contraparte una vez cada 90 días', function () {
    $cuentan = calculoDeIndicador()->hechosQueCuentan([
        hechoDePrueba('reporte_confirmado', 1, 'proveedor:1'),
        hechoDePrueba('reclamo_en_contra', 1, 'proveedor:1'),
        hechoDePrueba('reclamo_en_contra', 2, 'proveedor:1', null, '2027-03-20'),
        hechoDePrueba('reclamo_parcial', 3, 'proveedor:2'),
        hechoDePrueba('rescision', 4, 'proveedor:3', 0),
        hechoDePrueba('reporte_confirmado', 5, 'proveedor:1', null, '2026-11-01'),
    ]);

    expect(array_column($cuentan, 'puntos'))->toBe([3, 2, 1]);
});

test('una sola mala nota, o la misma persona repetida, no mueve de verde', function () {
    $calculo = calculoDeIndicador();

    expect($calculo->promedio([calificacionDePrueba(1, 1, 'cliente:1')]))->toBeNull()
        ->and($calculo->promedio(array_map(fn (int $i) => calificacionDePrueba(1, $i, 'cliente:1'), range(1, 8))))->toBeNull();
});

test('con 5 calificaciones de 3 personas el promedio bajo pesa, y cada persona una sola vez', function () {
    $malas = [calificacionDePrueba(2, 1, 'a'), calificacionDePrueba(2, 2, 'b'), calificacionDePrueba(2, 3, 'c'), calificacionDePrueba(2, 4, 'a'), calificacionDePrueba(2, 5, 'b')];
    $venganza = [...array_map(fn (int $i) => calificacionDePrueba(1, $i, 'a'), range(1, 6)), calificacionDePrueba(5, 7, 'b'), calificacionDePrueba(5, 8, 'c')];

    expect(calculoDeIndicador()->promedio($malas))->toBe(['valor' => '2.00', 'cantidad' => 5, 'puntos' => 5])
        ->and(calculoDeIndicador()->promedio($venganza)['puntos'])->toBe(0)
        ->and(calculoDeIndicador()->promedio($malas, [1]))->toBeNull();
});

test('quien hizo algo el día de su registro sigue los tramos desde su última actividad', function () {
    $hoy = new DateTimeImmutable('2027-04-01');
    $alta = $hoy->modify('-60 days');

    expect(calculoDeIndicador()->resultado(0, $alta, $alta, $hoy, hizoAlgo: true))->toBe(['posicion' => 25, 'nivel' => 'poco_uso'])
        ->and(calculoDeIndicador()->resultado(0, $alta, $alta, $hoy))->toBe(['posicion' => 100, 'nivel' => 'sin_actividad']);
});
