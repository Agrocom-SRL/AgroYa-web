<?php

use App\Dominios\Compartido\Aplicacion\ConfiguracionDeCorreo;
use App\Dominios\Compartido\Infraestructura\Eloquent\Configuracion;
use App\Dominios\Seguridad\Aplicacion\IniciarVerificacionDeCelular;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Infraestructura\Codigos\CorreoDeCodigoLocal;
use App\Dominios\Seguridad\Infraestructura\Codigos\EnviadorDeCodigoPorCorreoLocal;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Http\RespuestasDeCodigo;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Esquema;

/*
 * Canal de desarrollo: en APP_ENV `local` y sin SMS configurado, el código del celular va por correo a Mailpit.
 */

final class SmsDePruebaParaCorreoLocal implements EnviadorDeCodigo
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
        'agrega_correo_a_sec_verificaciones_telefono',
        'create_plt_bitacoras_table',
        'create_plt_configuraciones_table',
    ]);
    DB::table('sec_verificaciones_telefono')->delete();
    DB::table('plt_configuraciones')->delete();
    Cache::flush();
    Mail::fake();
    SmsDePruebaParaCorreoLocal::$configurado = false;
    SmsDePruebaParaCorreoLocal::$enviados = [];
    app()->instance(EnviadorDeCodigo::class, new EnviadorDeCodigoPorCorreoLocal(new SmsDePruebaParaCorreoLocal));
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

/**
 * El caso de uso con celular, como lo atendía `iniciar` antes de Firebase: la ruta pública ya no lo llama con celular
 * (responde `modo: firebase`, ADR 0087 paso 3), pero el canal de desarrollo sigue sirviendo a los códigos por SMS.
 */
function iniciarCelularLocal(): TestResponse
{
    try {
        $iniciada = app(IniciarVerificacionDeCelular::class)->ejecutar('71234567', 'cliente');
    } catch (CanalNoDisponible $falla) {
        return TestResponse::fromBaseResponse(RespuestasDeCodigo::de($falla));
    }

    return TestResponse::fromBaseResponse(response()->json(['verificacion_id' => $iniciada->verificacionId, 'expira_en' => $iniciada->expiraEn->toIso8601String(), 'reenviar_en' => $iniciada->reenviarEn->toIso8601String()], 202));
}

it('en local sin SMS envía el código por correo y responde 202', function () {
    app()['env'] = 'local';

    $respuesta = iniciarCelularLocal()->assertStatus(202)->assertJsonStructure(['verificacion_id', 'expira_en', 'reenviar_en']);

    Mail::assertSent(CorreoDeCodigoLocal::class, function (CorreoDeCodigoLocal $correo): bool {
        return $correo->hasTo('codigos@agroya.local')
            && $correo->mailer === 'codigo_local'
            && $correo->telefono === '+59171234567'
            && preg_match('/^\d{6}$/', $correo->codigo) === 1
            && str_contains($correo->envelope()->subject, '+59171234567');
    });
    expect(SmsDePruebaParaCorreoLocal::$enviados)->toBe([]);

    // El código del correo confirma la verificación.
    $codigo = null;
    Mail::assertSent(CorreoDeCodigoLocal::class, function (CorreoDeCodigoLocal $correo) use (&$codigo): bool {
        $codigo = $correo->codigo;

        return true;
    });
    $this->postJson('/api/verificacion-celular/confirmar', ['verificacion_id' => $respuesta->json('verificacion_id'), 'codigo' => $codigo])
        ->assertOk();
});

it('en production sin SMS responde 503 aunque la variable esté activa', function () {
    app()['env'] = 'production';

    iniciarCelularLocal()->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');

    Mail::assertNothingSent();
});

it('en testing sin SMS responde 503 aunque la variable esté activa', function () {
    iniciarCelularLocal()->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');

    Mail::assertNothingSent();
});

it('en local con la variable apagada responde 503', function () {
    app()['env'] = 'local';
    config(['verificacion.correo_local.activo' => false]);

    iniciarCelularLocal()->assertStatus(503);

    Mail::assertNothingSent();
});

it('en local con SMS configurado usa SMS y no el correo', function () {
    app()['env'] = 'local';
    SmsDePruebaParaCorreoLocal::$configurado = true;

    iniciarCelularLocal()->assertStatus(202);

    expect(SmsDePruebaParaCorreoLocal::$enviados)->toBe(['+59171234567']);
    Mail::assertNothingSent();
});

it('el contenedor envuelve el enviador enrutado con el canal de desarrollo', function () {
    app()->forgetInstance(EnviadorDeCodigo::class);

    expect(app(EnviadorDeCodigo::class))->toBeInstanceOf(EnviadorDeCodigoPorCorreoLocal::class);
});

it('en local sale por el mailer de Mailpit aunque el panel tenga un SMTP real con TLS', function () {
    app()['env'] = 'local';
    foreach (['correo.proveedor' => 'otro', 'correo.host' => 'smtp.empresa.com', 'correo.puerto' => '587', 'correo.cifrado' => 'tls', 'correo.usuario' => 'info@empresa.com'] as $clave => $valor) {
        Configuracion::query()->create(['clave' => $clave, 'grupo' => 'correo', 'es_secreto' => false, 'valor' => $valor]);
    }
    app(ConfiguracionDeCorreo::class)->aplicar();

    iniciarCelularLocal()->assertStatus(202);

    Mail::assertSent(CorreoDeCodigoLocal::class, fn (CorreoDeCodigoLocal $correo): bool => $correo->mailer === 'codigo_local');
    // El panel reescribió el mailer por defecto, pero no el de Mailpit.
    expect(config('mail.mailers.smtp.host'))->toBe('smtp.empresa.com')
        ->and(config('mail.mailers.smtp.require_tls'))->toBeTrue()
        ->and(config('mail.mailers.codigo_local.host'))->toBe('mail')
        ->and(config('mail.mailers.codigo_local.port'))->toBe(1025)
        ->and(config('mail.mailers.codigo_local.username'))->toBeNull()
        ->and(config('mail.mailers.codigo_local.require_tls'))->toBeFalse()
        ->and(config('mail.mailers.codigo_local.auto_tls'))->toBeFalse();
});

it('con Mailpit apagado responde 503, avisa sin el código y no deja la verificación', function () {
    app()['env'] = 'local';
    // Transporte real contra un puerto cerrado: la conexión se rechaza al instante.
    config(['mail.mailers.codigo_local.host' => '127.0.0.1', 'mail.mailers.codigo_local.port' => 1, 'mail.mailers.codigo_local.timeout' => 2]);
    Mail::swap(new MailManager(app()));
    Log::spy();

    iniciarCelularLocal()->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');

    Log::shouldHaveReceived('warning')->withArgs(function (string $mensaje, array $contexto): bool {
        $texto = $mensaje.json_encode($contexto);

        return str_contains($mensaje, 'Mailpit')
            && $contexto['mailer'] === 'codigo_local'
            && preg_match('/\d{6}/', $texto) !== 1
            && ! str_contains($texto, '71234567');
    })->once();
    expect(SecVerificacionDeTelefono::query()->count())->toBe(0);
});
