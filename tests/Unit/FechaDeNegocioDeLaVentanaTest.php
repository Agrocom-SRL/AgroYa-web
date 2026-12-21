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

/*
 * La fecha deseada (`ventana_desde`) es de hoy en adelante, nunca hacia atrás: un `ventana_hasta` todavía no vencido
 * no basta para que un `ventana_desde` vencido pase (regla del dueño, 2026-12-21).
 */
it('rechaza una fecha deseada (ventana_desde) de ayer, con el error en ese campo', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'UTC'));

    try {
        PublicarSolicitud::validarVentanaDe('2026-12-20', '2026-12-13');
        test()->fail('Debió rechazar la fecha deseada vencida.');
    } catch (SolicitudInvalida $excepcion) {
        expect($excepcion->campo)->toBe('ventana_desde');
    }
});

it('acepta como fecha deseada el día de hoy en Bolivia', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'UTC'));

    PublicarSolicitud::validarVentanaDe('2026-12-20', '2026-12-14');

    expect(PublicarSolicitud::hoyDeNegocio()->toDateString())->toBe('2026-12-14');
});

it('acepta como fecha deseada el día de mañana en Bolivia', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'UTC'));

    PublicarSolicitud::validarVentanaDe('2026-12-20', '2026-12-15');

    expect(true)->toBeTrue();
});

it('acepta como fecha deseada el día de hoy en Bolivia a las 21:00 (01:00 UTC del día siguiente), el mismo borde de medianoche', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'UTC'));

    PublicarSolicitud::validarVentanaDe(null, '2026-12-14');

    expect(fn () => PublicarSolicitud::validarVentanaDe(null, '2026-12-13'))
        ->toThrow(SolicitudInvalida::class);
});
