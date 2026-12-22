<?php

use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Notificaciones\Aplicacion\DispositivosPush;
use App\Dominios\Notificaciones\Aplicacion\EntregarNotificacion;
use App\Dominios\Notificaciones\Contratos\EnviadorDePush;
use App\Dominios\Notificaciones\Dominio\CanalPush;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;
use App\Dominios\Notificaciones\Dominio\MensajePush;
use App\Dominios\Notificaciones\Dominio\PerfilSonoroPush;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\EnviadorDePushNulo;
use App\Dominios\Notificaciones\Infraestructura\Fcm\CredencialFcm;
use App\Dominios\Notificaciones\Infraestructura\Fcm\EnviadorDePushFcm;
use App\Dominios\Notificaciones\Infraestructura\Jobs\EnviarPushDeAviso;
use App\Dominios\Seguridad\Contratos\CanalesDeAvisoDeCuenta;
use App\Dominios\Seguridad\Contratos\Eventos\SesionDeDispositivoRevocada;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Notificaciones push con FCM (ADR 0059): el cliente HTTP v1 contra respuestas falsas de Google, la credencial,
 * qué avisos salen por push y con qué carga, y el reparto real (`AvisoDeNegociacion` → aviso → push) sobre las
 * tablas reales. Ninguna prueba sale a la red ni usa una llave real: la llave RSA se genera aquí.
 */

uses(TestCase::class);

beforeEach(function () {
    app()->setLocale('es');
    // Estas pruebas no montan las tablas de Solicitudes: el contrato no trae nada y el push sale sin estado.
    app()->instance(LecturaContextoSolicitudes::class, new class implements LecturaContextoSolicitudes
    {
        public function porIds(array $ids): array
        {
            return [];
        }

        public function conteoPorEstado(): array
        {
            return [];
        }
    });
});

/** @return array{0: string, 1: string} JSON de una cuenta de servicio falsa y su llave privada */
function fcmCuentaFalsa(): array
{
    $llave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($llave, $privada);

    return [json_encode(['client_email' => 'push@agroya-prueba.iam.gserviceaccount.com', 'private_key' => $privada, 'project_id' => 'agroya-prueba']), $privada];
}

function fcmEnviador(): EnviadorDePushFcm
{
    Cache::flush();
    config(['fcm.espera_ms' => 1, 'fcm.reintentos' => 2]);

    return new EnviadorDePushFcm(CredencialFcm::desdeConfiguracion(fcmCuentaFalsa()[0]));
}

function fcmMensaje(): MensajePush
{
    return new MensajePush('Titulo', 'Cuerpo', CanalPush::Ofertas, ['tipo' => 'oferta_recibida', 'recurso_id' => '5']);
}

// ── Cliente FCM ─────────────────────────────────────────────────────────────

test('envía por FCM v1 con prioridad alta, canal y data en cadenas, firmando el token OAuth con la cuenta de servicio', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.falso', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/agroya-prueba/messages/1']),
    ]);

    $invalidos = fcmEnviador()->enviar(['tok-1'], fcmMensaje());

    expect($invalidos)->toBe([]);

    Http::assertSent(function ($peticion) {
        if (! str_contains($peticion->url(), 'oauth2.googleapis.com')) {
            return false;
        }

        [$cabecera, $carga] = explode('.', $peticion['assertion']);
        $datos = json_decode(base64_decode(strtr($carga, '-_', '+/')), true);

        return $peticion['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
            && $datos['iss'] === 'push@agroya-prueba.iam.gserviceaccount.com'
            && $datos['scope'] === 'https://www.googleapis.com/auth/firebase.messaging'
            && json_decode(base64_decode(strtr($cabecera, '-_', '+/')), true)['alg'] === 'RS256';
    });

    Http::assertSent(function ($peticion) {
        if (! str_contains($peticion->url(), 'fcm.googleapis.com')) {
            return false;
        }

        $mensaje = $peticion['message'];

        return $peticion->url() === 'https://fcm.googleapis.com/v1/projects/agroya-prueba/messages:send'
            && $peticion->hasHeader('Authorization', 'Bearer ya29.falso')
            && $mensaje['token'] === 'tok-1'
            && $mensaje['android']['priority'] === 'HIGH'
            && $mensaje['android']['notification']['channel_id'] === 'ofertas'
            && $mensaje['notification'] === ['title' => 'Titulo', 'body' => 'Cuerpo']
            && $mensaje['data'] === ['tipo' => 'oferta_recibida', 'recurso_id' => '5'];
    });
});

test('el token de acceso se reutiliza entre envíos', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.falso']),
        'fcm.googleapis.com/*' => Http::response(['name' => 'm']),
    ]);

    $enviador = fcmEnviador();
    $enviador->enviar(['a', 'b'], fcmMensaje());
    $enviador->enviar(['c'], fcmMensaje());

    Http::assertSentCount(4); // 1 OAuth + 3 mensajes
});

test('un token UNREGISTERED se devuelve como inválido y un fallo de otro aparato no frena a los demás', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.falso']),
        'fcm.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
            ->push(['error' => ['status' => 'INVALID_ARGUMENT']], 400)
            ->push(['name' => 'm']),
    ]);

    $invalidos = fcmEnviador()->enviar(['muerto', 'mal-formado', 'vivo'], fcmMensaje());

    expect($invalidos)->toBe(['muerto']);
});

test('reintenta ante 503 y entrega al segundo intento', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.falso']),
        'fcm.googleapis.com/*' => Http::sequence()->push([], 503)->push(['name' => 'm']),
    ]);

    expect(fcmEnviador()->enviar(['tok'], fcmMensaje()))->toBe([]);

    Http::assertSentCount(3);
});

test('si Google no responde el envío se reporta sin tokens ni texto y no lanza', function () {
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response([], 500),
    ]);
    Log::spy();

    expect(fcmEnviador()->enviar(['tok-secreto'], fcmMensaje()))->toBe([]);

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $mensaje, array $contexto): bool => ! str_contains(json_encode($contexto), 'tok-secreto')
        && ! str_contains(json_encode($contexto), 'Cuerpo'));
});

// ── Credencial ──────────────────────────────────────────────────────────────

test('la credencial acepta el JSON en la variable o la ruta de un archivo, y sin ella no hay nada', function () {
    [$json] = fcmCuentaFalsa();
    $ruta = tempnam(sys_get_temp_dir(), 'fcm');
    file_put_contents($ruta, $json);

    expect(CredencialFcm::desdeConfiguracion(null))->toBeNull()
        ->and(CredencialFcm::desdeConfiguracion('  '))->toBeNull()
        ->and(CredencialFcm::desdeConfiguracion($json)->proyecto)->toBe('agroya-prueba')
        ->and(CredencialFcm::desdeConfiguracion($ruta)->correo)->toBe('push@agroya-prueba.iam.gserviceaccount.com')
        ->and(CredencialFcm::desdeConfiguracion($json, 'otro-proyecto')->proyecto)->toBe('otro-proyecto');

    unlink($ruta);

    // Relativa a base_path(), como el valor por defecto de .env.example.
    $relativa = 'storage/framework/testing/fcm-prueba.json';
    @mkdir(base_path(dirname($relativa)), 0775, true);
    file_put_contents(base_path($relativa), $json);

    expect(CredencialFcm::desdeConfiguracion($relativa)->proyecto)->toBe('agroya-prueba')
        ->and(CredencialFcm::desdeConfiguracion('storage/app/firebase/no-existe.json'))->toBeNull();

    unlink(base_path($relativa));
});

test('una credencial inválida falla sin copiar su contenido en el mensaje', function () {
    try {
        CredencialFcm::desdeConfiguracion('{"private_key": "SECRETO-123"}');
        $this->fail('Debió lanzar.');
    } catch (InvalidArgumentException $excepcion) {
        expect($excepcion->getMessage())->not->toContain('SECRETO-123');
    }
});

test('sin credencial el envío es un no-op registrado sin datos sensibles y sin llamar a la red', function () {
    Http::fake();
    Log::spy();
    config(['fcm.credenciales' => null]);
    app()->forgetInstance(EnviadorDePush::class);

    $enviador = app(EnviadorDePush::class);

    expect($enviador)->toBeInstanceOf(EnviadorDePushNulo::class)
        ->and($enviador->enviar(['tok-secreto'], fcmMensaje()))->toBe([]);

    Http::assertNothingSent();
    Log::shouldHaveReceived('debug')->once()->withArgs(fn (string $m, array $c): bool => ! str_contains(json_encode($c), 'tok-secreto'));
});

test('con credencial válida el contrato se resuelve al cliente FCM y con una rota queda apagado', function () {
    config(['fcm.credenciales' => fcmCuentaFalsa()[0]]);
    app()->forgetInstance(EnviadorDePush::class);
    expect(app(EnviadorDePush::class))->toBeInstanceOf(EnviadorDePushFcm::class);

    config(['fcm.credenciales' => '/ruta/que/no/existe.json']);
    app()->forgetInstance(EnviadorDePush::class);
    Exceptions::fake();
    expect(app(EnviadorDePush::class))->toBeInstanceOf(EnviadorDePushNulo::class);
});

// ── Qué avisos salen y con qué carga ────────────────────────────────────────

test('cada tipo de aviso que sale por push tiene canal, título y cuerpo', function () {
    $canales = [];

    foreach (TipoNotificacion::cases() as $tipo) {
        $canal = CanalPush::deTipo($tipo);

        if ($canal === null) {
            continue;
        }

        $canales[$tipo->value] = $canal->value;
        expect(Lang::has("push.titulo.{$tipo->value}"))->toBeTrue("falta push.titulo.{$tipo->value}")
            ->and(Lang::has("push.cuerpo.{$tipo->value}"))->toBeTrue("falta push.cuerpo.{$tipo->value}");
    }

    expect($canales['nueva_solicitud_abierta'])->toBe('nuevas_solicitudes')
        ->and($canales['solicitud_adjudicada'])->toBe('ofertas')
        ->and($canales['oferta_recibida'])->toBe('ofertas')
        ->and($canales['precio_cambiado'])->toBe('ofertas')
        ->and($canales['oferta_creada'])->toBe('ofertas')
        ->and($canales['solicitud_reabierta'])->toBe('ofertas')
        ->and($canales['mensaje_nuevo'])->toBe('mensajes')
        ->and($canales['ticket_respondido'])->toBe('cuenta')
        ->and($canales['solicitud_finalizada'])->toBe('ofertas')
        ->and($canales['solicitud_rescindida'])->toBe('ofertas')
        // Avisos del panel y del modelo anterior no salen por push.
        ->and(CanalPush::deTipo(TipoNotificacion::TicketCreado))->toBeNull()
        ->and(CanalPush::deTipo(TipoNotificacion::ProveedorRegistrado))->toBeNull()
        // Los reclamos y la revisión de un reporte del chat salen por el canal cuenta.
        ->and($canales['reclamo_abierto'])->toBe('cuenta')
        ->and($canales['reclamo_resuelto'])->toBe('cuenta')
        ->and($canales['reclamo_apelado'])->toBe('cuenta')
        ->and($canales['reclamo_respondido'])->toBe('cuenta')
        ->and($canales['reporte_revisado'])->toBe('cuenta')
        ->and($canales['solicitud_editada'])->toBe('ofertas');
});

// ── Reparto real: aviso → push ──────────────────────────────────────────────

function pushRepartoMundo(): object
{
    Esquema::migrar(['create_plt_bitacoras_table', 'create_ntf_notificaciones_table', 'create_ntf_dispositivos_table', 'agrega_app_y_sesion_a_ntf_dispositivos', 'create_ntf_preferencias_avisos_table', 'create_sec_usuario_preferencias_table']);
    DB::table('ntf_notificaciones')->delete();
    DB::table('ntf_dispositivos')->delete();
    DB::table('ntf_preferencias_avisos')->delete();
    Exceptions::fake();

    $enviador = new class implements EnviadorDePush
    {
        /** @var list<array{tokens: list<string>, mensaje: MensajePush}> */
        public array $enviados = [];

        public function enviar(array $tokens, MensajePush $mensaje): array
        {
            $this->enviados[] = ['tokens' => $tokens, 'mensaje' => $mensaje];

            return [];
        }
    };
    app()->instance(EnviadorDePush::class, $enviador);
    app()->forgetInstance(DispositivosPush::class);
    app()->forgetInstance(EntregarNotificacion::class);

    return $enviador;
}

test('un aviso de la negociación sale por push solo al destinatario con la forma exacta del data y sin datos sensibles', function () {
    $enviador = pushRepartoMundo();
    $push = app(DispositivosPush::class);
    $push->registrar(10, 'tok-destinatario', 'android', 'proveedor', 1);
    $push->registrar(11, 'tok-otro', 'android', 'proveedor', 2);

    event(new AvisoDeNegociacion('nueva_solicitud_abierta', 'nueva_solicitud_abierta:55', [
        'solicitud' => 55, 'hectareas' => '120.00', 'precio' => '85.00', 'telefono' => '70000000', 'cliente' => 'Juan Perez',
    ], 55, [10]));

    expect($enviador->enviados)->toHaveCount(1)
        ->and($enviador->enviados[0]['tokens'])->toBe(['tok-destinatario']);

    $mensaje = $enviador->enviados[0]['mensaje'];
    $avisoId = (string) DB::table('ntf_notificaciones')->where('usuario_id', 10)->value('id');

    expect($mensaje->canal)->toBe(CanalPush::NuevasSolicitudes)
        ->and($mensaje->datos)->toBe([
            'tipo' => 'nueva_solicitud_abierta',
            'recurso_tipo' => 'solicitud',
            'recurso_id' => '55',
            'carga' => 'solicitud:55',
            'canal' => 'nuevas_solicitudes',
            'categoria' => 'nuevas_solicitudes',
            'aviso_id' => $avisoId,
            'alarma' => '1',
        ]);

    $todo = json_encode([$mensaje->titulo, $mensaje->cuerpo, $mensaje->datos]);
    expect($todo)->not->toContain('70000000')->not->toContain('Juan')->not->toContain('120')->not->toContain('85.00');
});

test('repetir el mismo hecho no vuelve a enviar el push', function () {
    $enviador = pushRepartoMundo();
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');
    $evento = new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:9', ['solicitud' => 5], 5, [10]);

    event($evento);
    event($evento);

    expect($enviador->enviados)->toHaveCount(1)
        ->and($enviador->enviados[0]['mensaje']->canal)->toBe(CanalPush::Mensajes)
        ->and($enviador->enviados[0]['mensaje']->datos['carga'])->toBe('solicitud:5');
});

test('un aviso que no sale por push se guarda en la campana pero no se envía', function () {
    $enviador = pushRepartoMundo();
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');

    event(new AvisoDeNegociacion('equipo_en_camino', 'equipo_en_camino:3', ['solicitud' => 3], 3, [10]));

    expect(DB::table('ntf_notificaciones')->count())->toBe(1)->and($enviador->enviados)->toBe([]);
});

test('el push se encola en un job, una vez por destinatario, y el envío corre al procesar la cola', function () {
    $enviador = pushRepartoMundo();
    Queue::fake();
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');
    app(DispositivosPush::class)->registrar(11, 'tok-b', 'android');

    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:77', ['solicitud' => 5], 5, [10, 11]));

    Queue::assertPushed(EnviarPushDeAviso::class, 2);
    Queue::assertPushedOn('default', EnviarPushDeAviso::class);
    expect($enviador->enviados)->toBe([])->and(DB::table('ntf_notificaciones')->count())->toBe(2);

    Queue::pushed(EnviarPushDeAviso::class)->each(fn (EnviarPushDeAviso $job) => $job->handle(app(DispositivosPush::class)));
    expect($enviador->enviados)->toHaveCount(2);
});

test('sin destinatarios (preferencia apagada) no se encola ningún push', function () {
    pushRepartoMundo();
    Queue::fake();

    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:78', ['solicitud' => 5], 5, []));

    Queue::assertNothingPushed();
});

test('si el envío del push falla el aviso queda guardado y el evento no se rompe', function () {
    pushRepartoMundo();
    app()->instance(EnviadorDePush::class, new class implements EnviadorDePush
    {
        public function enviar(array $tokens, MensajePush $mensaje): array
        {
            throw new RuntimeException('FCM caído');
        }
    });
    app()->forgetInstance(DispositivosPush::class);
    app()->forgetInstance(EntregarNotificacion::class);
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');

    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:79', ['solicitud' => 5], 5, [10]));

    expect(DB::table('ntf_notificaciones')->where('usuario_id', 10)->count())->toBe(1);
});

test('revocar la sesión borra el token y el aviso siguiente ya no llega a ese aparato', function () {
    $enviador = pushRepartoMundo();
    app(DispositivosPush::class)->registrar(10, 'tok', 'android', 'proveedor', 4);

    event(new SesionDeDispositivoRevocada(4, 10));
    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:10', ['solicitud' => 5], 5, [10]));

    expect($enviador->enviados)->toBe([]);
});

// ── Sonido propio y alarma (ADR 0068) ───────────────────────────────────────

/** @return array<string, mixed> el `message` que FCM recibiría */
function fcmCuerpoDe(MensajePush $mensaje): array
{
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.falso']),
        'fcm.googleapis.com/*' => Http::response(['name' => 'm']),
    ]);

    fcmEnviador()->enviar(['tok-1'], $mensaje);

    $cuerpo = null;
    Http::assertSent(function ($peticion) use (&$cuerpo) {
        if (str_contains($peticion->url(), 'fcm.googleapis.com')) {
            $cuerpo = $peticion['message'];
        }

        return true;
    });

    return $cuerpo;
}

function fcmMensajeDeTipo(TipoNotificacion $tipo): MensajePush
{
    $categoria = CategoriaDeAviso::deTipo($tipo);

    return new MensajePush('T', 'C', CanalPush::deTipo($tipo), ['tipo' => $tipo->value], $categoria->perfil(), $tipo === TipoNotificacion::NuevaSolicitudAbierta, $categoria);
}

test('cada familia de avisos va a su canal versionado con su sonido en Android e iOS', function (TipoNotificacion $tipo, string $canalAndroid, ?string $sonido, string $sonidoIos) {
    $cuerpo = fcmCuerpoDe(fcmMensajeDeTipo($tipo));

    expect($cuerpo['android']['notification']['channel_id'])->toBe($canalAndroid)
        ->and($cuerpo['android']['notification']['sound'] ?? null)->toBe($sonido)
        ->and($cuerpo['apns']['payload']['aps']['sound'])->toBe($sonidoIos)
        ->and($cuerpo['apns']['headers'])->toBe(['apns-priority' => '10', 'apns-push-type' => 'alert']);
})->with([
    'nueva solicitud' => [TipoNotificacion::NuevaSolicitudAbierta, 'nuevas_solicitudes_v2', 'agroya_nueva_solicitud', 'agroya_nueva_solicitud.caf'],
    'oferta recibida' => [TipoNotificacion::OfertaRecibida, 'ofertas_v2', 'agroya_oferta', 'agroya_oferta.caf'],
    'trabajo rescindido' => [TipoNotificacion::SolicitudRescindida, 'rescisiones_v1', 'agroya_rescision', 'agroya_rescision.caf'],
    'mensaje' => [TipoNotificacion::MensajeNuevo, 'mensajes_v2', 'agroya_mensaje', 'agroya_mensaje.caf'],
    'cuenta' => [TipoNotificacion::SujetoAprobado, 'cuenta', null, 'default'],
    'soporte' => [TipoNotificacion::TicketRespondido, 'soporte_v1', null, 'default'],
    'estado de la oferta' => [TipoNotificacion::OfertaRechazada, 'estado_de_mis_ofertas_v1', null, 'default'],
    'adjudicación' => [TipoNotificacion::SolicitudAdjudicada, 'adjudicacion_v1', 'agroya_oferta', 'agroya_oferta.caf'],
    'cancelación' => [TipoNotificacion::SolicitudCancelada, 'cancelaciones_v1', 'agroya_rescision', 'agroya_rescision.caf'],
    'cambio de solicitud' => [TipoNotificacion::SolicitudEditada, 'cambios_de_solicitud_v1', null, 'default'],
    'trabajo' => [TipoNotificacion::TrabajoIniciado, 'trabajo_v1', null, 'default'],
]);

test('la rescisión conserva la categoría ofertas para la campana y el data', function () {
    expect(CanalPush::deTipo(TipoNotificacion::SolicitudRescindida))->toBe(CanalPush::Ofertas)
        ->and(PerfilSonoroPush::deTipo(TipoNotificacion::SolicitudRescindida))->toBe(PerfilSonoroPush::Rescision)
        ->and(PerfilSonoroPush::deTipo(TipoNotificacion::SolicitudAdjudicada))->toBe(PerfilSonoroPush::Oferta);
});

test('la nueva solicitud sale como alarma: prioridad máxima, time-sensitive y notificación más datos', function () {
    $cuerpo = fcmCuerpoDe(fcmMensajeDeTipo(TipoNotificacion::NuevaSolicitudAbierta));

    expect($cuerpo['android']['priority'])->toBe('HIGH')
        ->and($cuerpo['android']['notification']['notification_priority'])->toBe('PRIORITY_MAX')
        ->and($cuerpo['apns']['payload']['aps']['interruption-level'])->toBe('time-sensitive')
        ->and($cuerpo['apns']['payload']['aps'])->not->toHaveKey('alert')
        ->and($cuerpo['notification'])->toBe(['title' => 'T', 'body' => 'C']);
});

test('sin alarma no hay time-sensitive ni prioridad máxima', function () {
    $mensaje = new MensajePush('T', 'C', CanalPush::NuevasSolicitudes, ['tipo' => 'nueva_solicitud_abierta'], PerfilSonoroPush::NuevaSolicitud, false);
    $cuerpo = fcmCuerpoDe($mensaje);

    expect($cuerpo['apns']['payload']['aps'])->not->toHaveKey('interruption-level')
        ->and($cuerpo['android']['notification'])->not->toHaveKey('notification_priority')
        ->and($cuerpo['android']['notification']['channel_id'])->toBe('nuevas_solicitudes_v2');
});

test('con alarma_solo_datos Android recibe solo data con título y cuerpo e iOS conserva su alerta', function () {
    config(['fcm.alarma_solo_datos' => true]);
    $cuerpo = fcmCuerpoDe(fcmMensajeDeTipo(TipoNotificacion::NuevaSolicitudAbierta));

    expect($cuerpo)->not->toHaveKey('notification')
        ->and($cuerpo['android'])->not->toHaveKey('notification')
        ->and($cuerpo['android']['priority'])->toBe('HIGH')
        ->and($cuerpo['data']['titulo'])->toBe('T')
        ->and($cuerpo['data']['cuerpo'])->toBe('C')
        ->and($cuerpo['apns']['payload']['aps']['alert'])->toBe(['title' => 'T', 'body' => 'C'])
        ->and($cuerpo['apns']['payload']['aps']['interruption-level'])->toBe('time-sensitive');
});

test('un mensaje sin perfil conserva el canal y el sonido por defecto', function () {
    $cuerpo = fcmCuerpoDe(fcmMensaje());

    expect($cuerpo['android']['notification'])->toBe(['channel_id' => 'ofertas'])
        ->and($cuerpo['apns']['payload']['aps']['sound'])->toBe('default');
});

// ── Canales del aviso de la cuenta (sonido y vibración, ADR 0099 punto 5 bis) ────

test('la cuenta con el canal de sonido apagado recibe el push sin sonido en Android ni en iOS', function () {
    $mensaje = new MensajePush('T', 'C', CanalPush::deTipo(TipoNotificacion::OfertaRecibida), ['tipo' => 'oferta_recibida'], PerfilSonoroPush::Oferta, sonido: false);
    $cuerpo = fcmCuerpoDe($mensaje);

    expect($cuerpo['android']['notification'])->not->toHaveKey('sound')
        ->and($cuerpo['apns']['payload']['aps'])->not->toHaveKey('sound')
        // El canal igual se arma: solo calla el sonido de este mensaje.
        ->and($cuerpo['android']['notification']['channel_id'])->toBe('ofertas_v2');
});

test('la cuenta con el canal de vibración apagado pide a Android no usar la vibración por defecto del canal', function () {
    $mensaje = new MensajePush('T', 'C', CanalPush::Ofertas, ['tipo' => 'oferta_recibida'], vibracion: false);
    $cuerpo = fcmCuerpoDe($mensaje);

    expect($cuerpo['android']['notification']['default_vibrate_timings'])->toBeFalse();
});

test('con los dos canales encendidos (lo normal) ninguno de los dos campos se fuerza', function () {
    $cuerpo = fcmCuerpoDe(fcmMensaje());

    expect($cuerpo['android']['notification'])->not->toHaveKey('default_vibrate_timings');
});

// ── La alarma ignora el canal de la cuenta (ADR 0068 puntos 4 y 6, ADR 0099 punto 5 bis) ────

/** Fuerza el canal que `ArmarPush` lee de la cuenta, sin tocar `sec_usuario_preferencias`. */
function conCanalesDeLaCuentaFijos(bool $sonido, bool $vibracion): void
{
    app()->instance(CanalesDeAvisoDeCuenta::class, new class($sonido, $vibracion) implements CanalesDeAvisoDeCuenta
    {
        public function __construct(private readonly bool $sonido, private readonly bool $vibracion) {}

        public function canales(int $usuarioId): array
        {
            return ['sonido' => $this->sonido, 'vibracion' => $this->vibracion];
        }
    });
    app()->forgetInstance(DispositivosPush::class);
    app()->forgetInstance(EntregarNotificacion::class);
}

test('la alarma de nueva solicitud suena y vibra aunque la cuenta tenga los dos canales apagados', function () {
    $enviador = pushRepartoMundo();
    conCanalesDeLaCuentaFijos(sonido: false, vibracion: false);
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');

    event(new AvisoDeNegociacion('nueva_solicitud_abierta', 'nueva_solicitud_abierta:60', [
        'solicitud' => 60, 'hectareas' => '10.00', 'precio' => '5.00', 'telefono' => '7', 'cliente' => 'Ana',
    ], 60, [10]));

    expect($enviador->enviados)->toHaveCount(1);
    $mensaje = $enviador->enviados[0]['mensaje'];

    expect($mensaje->alarma)->toBeTrue()
        ->and($mensaje->sonido)->toBeTrue()
        ->and($mensaje->vibracion)->toBeTrue();
});

test('un aviso que no es alarma sí respeta el canal apagado de la cuenta', function () {
    $enviador = pushRepartoMundo();
    conCanalesDeLaCuentaFijos(sonido: false, vibracion: false);
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');

    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:61', ['solicitud' => 5], 5, [10]));

    expect($enviador->enviados)->toHaveCount(1);
    $mensaje = $enviador->enviados[0]['mensaje'];

    expect($mensaje->alarma)->toBeFalse()
        ->and($mensaje->sonido)->toBeFalse()
        ->and($mensaje->vibracion)->toBeFalse();
});

test('un fallo al leer el canal de la cuenta se reporta, cae al valor por defecto y no frena a los demás destinatarios', function () {
    $enviador = pushRepartoMundo();
    app()->instance(CanalesDeAvisoDeCuenta::class, new class implements CanalesDeAvisoDeCuenta
    {
        public function canales(int $usuarioId): array
        {
            throw new RuntimeException('tabla caída');
        }
    });
    app()->forgetInstance(DispositivosPush::class);
    app()->forgetInstance(EntregarNotificacion::class);
    app(DispositivosPush::class)->registrar(10, 'tok-10', 'android');
    app(DispositivosPush::class)->registrar(11, 'tok-11', 'android');

    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:62', ['solicitud' => 5], 5, [10, 11]));

    expect($enviador->enviados)->toHaveCount(2);

    foreach ($enviador->enviados as $enviado) {
        expect($enviado['mensaje']->sonido)->toBeTrue()
            ->and($enviado['mensaje']->vibracion)->toBeTrue();
    }

    Exceptions::assertReported(RuntimeException::class);
});
