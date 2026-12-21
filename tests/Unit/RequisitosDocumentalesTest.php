<?php

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Verificacion\Dominio\RequisitosDocumentales;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Dominio\VencimientoDocumento;

/*
 * Política de verificación de proveedores (docs/politicas/verificacion_proveedores.md,
 * ADR 0032): qué documentos exige cada sujeto, cuándo está vigente uno y cuándo
 * avisa el proceso diario. Puro: las fechas llegan como parámetro.
 */

function hoyDeLaPrueba(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-11-23 15:30:00');
}

test('cada sujeto exige sus documentos obligatorios', function () {
    $requisitos = new RequisitosDocumentales;

    expect($requisitos->paraSujeto(TipoSujeto::Operador))->toBe([TipoDocumento::Selfie, TipoDocumento::CedulaAnverso, TipoDocumento::CedulaReverso])
        ->and($requisitos->paraSujeto(TipoSujeto::Dron))->toBe([])
        ->and($requisitos->paraSujeto(TipoSujeto::Cliente))->toBe([TipoDocumento::Selfie, TipoDocumento::CedulaAnverso, TipoDocumento::CedulaReverso])
        ->and($requisitos->paraSujeto(TipoSujeto::Proveedor))->toBe([TipoDocumento::Selfie, TipoDocumento::CedulaAnverso, TipoDocumento::CedulaReverso]);
});

test('todo requisito por defecto es un tipo de documento que existe', function () {
    foreach (RequisitosDocumentales::POR_DEFECTO as $sujeto => $tipos) {
        expect(TipoSujeto::tryFrom($sujeto))->not->toBeNull();

        foreach ($tipos as $tipo) {
            expect(TipoDocumento::tryFrom($tipo))->not->toBeNull();
        }
    }
});

test('solo un documento aprobado y no vencido cuenta como vigente', function () {
    $hoy = hoyDeLaPrueba();

    expect(RequisitosDocumentales::estaVigente('aprobado', null, $hoy))->toBeTrue()
        ->and(RequisitosDocumentales::estaVigente('aprobado', '2026-11-23', $hoy))->toBeTrue()
        ->and(RequisitosDocumentales::estaVigente('aprobado', '2026-11-22', $hoy))->toBeFalse()
        ->and(RequisitosDocumentales::estaVigente('en_revision', '2027-01-01', $hoy))->toBeFalse()
        ->and(RequisitosDocumentales::estaVigente('rechazado', null, $hoy))->toBeFalse()
        ->and(RequisitosDocumentales::estaVigente('vencido', null, $hoy))->toBeFalse();
});

test('el catálogo son la selfie, la cédula anverso y reverso y el documento de identidad del cliente, sin licencia', function () {
    expect(TipoDocumento::valores())->toBe(['selfie', 'cedula_anverso', 'cedula_reverso', 'documento_identidad'])
        ->and(TipoDocumento::tryFrom('licencia_conducir'))->toBeNull()
        ->and(TipoDocumento::tryFrom('cedula_identidad'))->toBeNull();
});

test('el estado documental: faltan las tres, o las que no tienen un documento aprobado y vigente', function () {
    $requisitos = new RequisitosDocumentales;

    expect($requisitos->faltantes(TipoSujeto::Operador, [], hoyDeLaPrueba()))->toBe([TipoDocumento::Selfie, TipoDocumento::CedulaAnverso, TipoDocumento::CedulaReverso]);

    $faltantes = $requisitos->faltantes(TipoSujeto::Operador, [
        ['tipo' => 'selfie', 'estado' => 'aprobado', 'vence_en' => null],
        ['tipo' => 'cedula_anverso', 'estado' => 'en_revision', 'vence_en' => null],
    ], hoyDeLaPrueba());

    expect($faltantes)->toBe([TipoDocumento::CedulaAnverso, TipoDocumento::CedulaReverso]);
});

test('con las tres aprobadas el estado documental está completo, aunque no tengan vencimiento', function () {
    $requisitos = new RequisitosDocumentales;
    $tres = [
        ['tipo' => 'selfie', 'estado' => 'aprobado', 'vence_en' => null],
        ['tipo' => 'cedula_anverso', 'estado' => 'aprobado', 'vence_en' => null],
        ['tipo' => 'cedula_reverso', 'estado' => 'aprobado', 'vence_en' => null],
    ];

    expect($requisitos->faltantes(TipoSujeto::Proveedor, $tres, hoyDeLaPrueba()))->toBe([])
        ->and($requisitos->faltantes(TipoSujeto::Operador, $tres, hoyDeLaPrueba()))->toBe([]);

    // Un tipo retirado (la licencia) no suple a ninguna de las tres.
    expect($requisitos->faltantes(TipoSujeto::Operador, [['tipo' => 'licencia_conducir', 'estado' => 'aprobado', 'vence_en' => null]], hoyDeLaPrueba()))->toBe([TipoDocumento::Selfie, TipoDocumento::CedulaAnverso, TipoDocumento::CedulaReverso]);
});

test('un documento nuevo vigente reemplaza al vencido del mismo tipo', function () {
    $requisitos = new RequisitosDocumentales;

    $faltantes = (new RequisitosDocumentales(['proveedor' => ['selfie']]))->faltantes(TipoSujeto::Proveedor, [
        ['tipo' => 'selfie', 'estado' => 'vencido', 'vence_en' => '2026-11-22'],
        ['tipo' => 'selfie', 'estado' => 'aprobado', 'vence_en' => '2027-11-22'],
    ], hoyDeLaPrueba());

    expect($faltantes)->toBe([]);
});

test('los requisitos son configurables sin tocar el dominio', function () {
    $requisitos = new RequisitosDocumentales(['operador' => ['cedula_anverso']]);

    expect($requisitos->paraSujeto(TipoSujeto::Operador))->toBe([TipoDocumento::CedulaAnverso])
        ->and($requisitos->paraSujeto(TipoSujeto::Dron))->toBe([]);
});

test('el vencimiento se clasifica por días calendario, sin que importe la hora del día', function () {
    $hoy = hoyDeLaPrueba();

    expect(VencimientoDocumento::clasificar(null, $hoy))->toBe(VencimientoDocumento::Vigente)
        ->and(VencimientoDocumento::clasificar('2026-11-22', $hoy))->toBe(VencimientoDocumento::Vencido)
        ->and(VencimientoDocumento::clasificar('2026-11-23', $hoy))->toBe(VencimientoDocumento::PorVencer7)
        ->and(VencimientoDocumento::clasificar('2026-11-30', $hoy))->toBe(VencimientoDocumento::PorVencer7)
        ->and(VencimientoDocumento::clasificar('2026-12-01', $hoy))->toBe(VencimientoDocumento::PorVencer30)
        ->and(VencimientoDocumento::clasificar('2026-12-23', $hoy))->toBe(VencimientoDocumento::PorVencer30)
        ->and(VencimientoDocumento::clasificar('2026-12-24', $hoy))->toBe(VencimientoDocumento::Vigente);
});

test('los días hasta el vencimiento cuentan desde el inicio de hoy', function () {
    expect(VencimientoDocumento::diasHasta('2026-11-23', hoyDeLaPrueba()))->toBe(0)
        ->and(VencimientoDocumento::diasHasta('2026-12-23', hoyDeLaPrueba()))->toBe(30)
        ->and(VencimientoDocumento::diasHasta('2026-11-20', hoyDeLaPrueba()))->toBe(-3);
});
