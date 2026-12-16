<?php

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Infraestructura\Codigos\EnviadorEnrutado;
use Illuminate\Support\Facades\Log;

/*
 * El canal `sms` sin proveedor (ADR 0086): en producción responde canal no disponible; en `local` y `testing`, con
 * `VERIFICACION_SMS_FALSO`, el código queda en el log para probar en simuladores.
 */

beforeEach(function () {
    config(['verificacion.modo_desarrollo' => false, 'verificacion.canales.sms.adaptador' => null, 'verificacion.sms_falso' => false]);
});

function destinoSms(): DestinoDeCodigo
{
    return new DestinoDeCodigo(CanalDeCodigo::Sms, '+59171234567', 'Ana');
}

it('sin proveedor de SMS el canal no está disponible', function () {
    $enviador = app(EnviadorEnrutado::class);

    expect($enviador->disponible(CanalDeCodigo::Sms))->toBeFalse()
        ->and(fn () => $enviador->enviar(destinoSms(), '482913', PropositoDeCodigo::VerificarTelefono))->toThrow(CanalNoDisponible::class);
});

it('en testing con el SMS falso el código queda en el log', function () {
    config(['verificacion.sms_falso' => true]);
    Log::spy();

    $enviador = app(EnviadorEnrutado::class);
    expect($enviador->disponible(CanalDeCodigo::Sms))->toBeTrue();

    $enviador->enviar(destinoSms(), '482913', PropositoDeCodigo::VerificarTelefono);

    Log::shouldHaveReceived('info')->withArgs(fn (string $mensaje, array $contexto): bool => $contexto['codigo'] === '482913' && $contexto['telefono'] === '+59171234567')->once();
});

it('en producción el SMS falso se ignora aunque la variable esté activa', function () {
    config(['verificacion.sms_falso' => true]);
    app()['env'] = 'production';

    expect(app(EnviadorEnrutado::class)->disponible(CanalDeCodigo::Sms))->toBeFalse();
});

it('WhatsApp ya no es un canal de código', function () {
    expect(CanalDeCodigo::tryFrom('whatsapp'))->toBeNull()
        ->and(array_map(fn (CanalDeCodigo $canal): string => $canal->value, CanalDeCodigo::cases()))->toBe(['sms', 'correo']);
});
