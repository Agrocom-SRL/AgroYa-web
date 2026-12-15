<?php

use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Codigos\CorreoDeCodigoLocal;
use App\Dominios\Seguridad\Infraestructura\Codigos\EnviadorDeCodigoPorCorreoLocal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Soporte\Esquema;

/*
 * Canal de desarrollo: en APP_ENV `local` y sin WhatsApp configurado, el código del celular va por correo a Mailpit.
 */

final class WhatsappDePruebaParaCorreoLocal implements EnviadorDeCodigo
{
    public static bool $configurado = false;

    /** @var list<string> */
    public static array $enviados = [];

    public function disponible(CanalDeCodigo $canal): bool
    {
        return self::$configurado;
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        self::$enviados[] = $destino->valor;
    }
}

beforeEach(function () {
    Esquema::migrar([
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
    ]);
    DB::table('sec_verificaciones_telefono')->delete();
    Cache::flush();
    Mail::fake();
    WhatsappDePruebaParaCorreoLocal::$configurado = false;
    WhatsappDePruebaParaCorreoLocal::$enviados = [];
    app()->instance(EnviadorDeCodigo::class, new EnviadorDeCodigoPorCorreoLocal(new WhatsappDePruebaParaCorreoLocal));
    config([
        'verificacion.celular.activo' => true,
        'verificacion.modo_desarrollo' => false,
        'verificacion.correo_local.activo' => true,
        'verificacion.correo_local.destinatario' => 'codigos@agroya.local',
    ]);
    $this->entornoOriginal = app()['env'];
});

afterEach(function () {
    app()['env'] = $this->entornoOriginal;
});

function iniciarCelularLocal()
{
    return test()->postJson('/api/verificacion-celular/iniciar', ['telefono' => '71234567', 'app' => 'cliente']);
}

it('en local sin WhatsApp envía el código por correo y responde 202', function () {
    app()['env'] = 'local';

    $respuesta = iniciarCelularLocal()->assertStatus(202)->assertJsonStructure(['verificacion_id', 'expira_en', 'reenviar_en']);

    Mail::assertSent(CorreoDeCodigoLocal::class, function (CorreoDeCodigoLocal $correo): bool {
        return $correo->hasTo('codigos@agroya.local')
            && $correo->telefono === '+59171234567'
            && preg_match('/^\d{6}$/', $correo->codigo) === 1
            && str_contains($correo->envelope()->subject, '+59171234567');
    });
    expect(WhatsappDePruebaParaCorreoLocal::$enviados)->toBe([]);

    // El código del correo confirma la verificación.
    $codigo = null;
    Mail::assertSent(CorreoDeCodigoLocal::class, function (CorreoDeCodigoLocal $correo) use (&$codigo): bool {
        $codigo = $correo->codigo;

        return true;
    });
    $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $respuesta->json('verificacion_id'), 'codigo' => $codigo])
        ->assertOk();
});

it('en production sin WhatsApp responde 503 aunque la variable esté activa', function () {
    app()['env'] = 'production';

    iniciarCelularLocal()->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');

    Mail::assertNothingSent();
});

it('en testing sin WhatsApp responde 503 aunque la variable esté activa', function () {
    iniciarCelularLocal()->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');

    Mail::assertNothingSent();
});

it('en local con la variable apagada responde 503', function () {
    app()['env'] = 'local';
    config(['verificacion.correo_local.activo' => false]);

    iniciarCelularLocal()->assertStatus(503);

    Mail::assertNothingSent();
});

it('en local con WhatsApp configurado usa WhatsApp y no el correo', function () {
    app()['env'] = 'local';
    WhatsappDePruebaParaCorreoLocal::$configurado = true;

    iniciarCelularLocal()->assertStatus(202);

    expect(WhatsappDePruebaParaCorreoLocal::$enviados)->toBe(['+59171234567']);
    Mail::assertNothingSent();
});

it('el contenedor envuelve el enviador enrutado con el canal de desarrollo', function () {
    app()->forgetInstance(EnviadorDeCodigo::class);

    expect(app(EnviadorDeCodigo::class))->toBeInstanceOf(EnviadorDeCodigoPorCorreoLocal::class);
});
