<?php

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\FalloDeEnvioDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Codigos\EnviadorEnrutado;
use App\Dominios\Seguridad\Infraestructura\Whatsapp\EnviadorWhatsappPlantilla;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Soporte\Esquema;

/*
 * Enviador del código por la plantilla de autenticación de WhatsApp (A6 del ADR 0082). Sin llamadas reales a Meta.
 */

beforeEach(function () {
    Esquema::migrar(['create_plt_configuraciones_table']);
    config([
        'verificacion.modo_desarrollo' => false,
        'verificacion.whatsapp.phone_number_id' => '109876543210',
        'verificacion.whatsapp.token' => 'token-secreto-de-meta',
        'verificacion.whatsapp.plantilla_nombre' => 'codigo_de_acceso',
        'verificacion.whatsapp.plantilla_idioma' => 'es',
        'verificacion.whatsapp.graph_version' => 'v21.0',
    ]);
});

function destinoWhatsapp(): DestinoDeCodigo
{
    return new DestinoDeCodigo(CanalDeCodigo::Whatsapp, '+59171234567', 'Ana');
}

it('envía la plantilla de autenticación con el código en el cuerpo y en el botón', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]], 200)]);

    (new EnviadorWhatsappPlantilla)->enviar(destinoWhatsapp(), '482913', PropositoDeCodigo::VerificarTelefono);

    Http::assertSentCount(1);
    Http::assertSent(function (Request $peticion) {
        return $peticion->url() === 'https://graph.facebook.com/v21.0/109876543210/messages'
            && $peticion->method() === 'POST'
            && $peticion->hasHeader('Authorization', 'Bearer token-secreto-de-meta')
            && $peticion->data() === [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => '59171234567',
                'type' => 'template',
                'template' => [
                    'name' => 'codigo_de_acceso',
                    'language' => ['code' => 'es'],
                    'components' => [
                        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => '482913']]],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => '482913']]],
                    ],
                ],
            ];
    });
});

it('sin token, sin número o sin plantilla no está disponible y no llama a Meta', function (string $respaldo) {
    Http::fake();
    config([$respaldo => '']);
    $enviador = new EnviadorWhatsappPlantilla;

    expect($enviador->disponible(CanalDeCodigo::Whatsapp))->toBeFalse()
        ->and(fn () => $enviador->enviar(destinoWhatsapp(), '482913', PropositoDeCodigo::VerificarTelefono))->toThrow(CanalNoDisponible::class);
    Http::assertNothingSent();
})->with(['verificacion.whatsapp.token', 'verificacion.whatsapp.phone_number_id', 'verificacion.whatsapp.plantilla_nombre']);

it('con la configuración completa está disponible por WhatsApp y no por otros canales', function () {
    $enviador = new EnviadorWhatsappPlantilla;

    expect($enviador->disponible(CanalDeCodigo::Whatsapp))->toBeTrue()
        ->and($enviador->disponible(CanalDeCodigo::Sms))->toBeFalse();
});

it('un error de Meta lanza el fallo con su código y sin filtrar el código, el token ni el teléfono', function () {
    Log::spy();
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['code' => 132001, 'message' => 'Template does not exist']], 400)]);

    try {
        (new EnviadorWhatsappPlantilla)->enviar(destinoWhatsapp(), '482913', PropositoDeCodigo::VerificarTelefono);
        $this->fail('Debía lanzar el fallo de envío.');
    } catch (FalloDeEnvioDeCodigo $e) {
        expect($e->estadoHttp)->toBe(400)
            ->and($e->codigoDelProveedor)->toBe(132001)
            ->and($e->getMessage())->toContain('132001')
            ->and($e->getMessage())->not->toContain('482913')
            ->and($e->getMessage())->not->toContain('token-secreto-de-meta')
            ->and($e->getMessage())->not->toContain('59171234567');
    }

    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('info');
});

it('en modo de desarrollo no llama a Meta aunque falte la configuración', function () {
    Http::fake();
    config(['verificacion.modo_desarrollo' => true, 'verificacion.whatsapp.token' => '']);
    $enviador = new EnviadorWhatsappPlantilla;

    expect($enviador->disponible(CanalDeCodigo::Whatsapp))->toBeTrue();
    $enviador->enviar(destinoWhatsapp(), '000000', PropositoDeCodigo::VerificarTelefono);
    Http::assertNothingSent();
});

it('el enrutador usa este adaptador por defecto para el canal whatsapp', function () {
    expect(config('verificacion.canales.whatsapp.adaptador'))->toBe(EnviadorWhatsappPlantilla::class);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => []], 200)]);

    app(EnviadorEnrutado::class)->enviar(destinoWhatsapp(), '482913', PropositoDeCodigo::VerificarTelefono);

    Http::assertSentCount(1);
});
