<?php

use App\Dominios\Solicitudes\Aplicacion\PublicarSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/*
 * La fecha de «hoy» para validar la ventana de una solicitud es la de Bolivia (America/La_Paz, UTC−4), no la de UTC:
 * desde las 20:00 de Bolivia el día UTC ya cambió, pero para la persona sigue siendo hoy.
 */
uses(TestCase::class);

afterEach(fn () => Carbon::setTestNow());

it('acepta como ventana hasta el día de hoy en Bolivia a las 21:00 (01:00 UTC del día siguiente)', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'UTC'));

    PublicarSolicitud::validarVentanaDe('2026-12-14');

    expect(PublicarSolicitud::hoyDeNegocio()->toDateString())->toBe('2026-12-14');
});

it('sigue rechazando ayer en Bolivia como ventana vencida', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'UTC'));

    expect(fn () => PublicarSolicitud::validarVentanaDe('2026-12-13'))
        ->toThrow(SolicitudInvalida::class);
});
