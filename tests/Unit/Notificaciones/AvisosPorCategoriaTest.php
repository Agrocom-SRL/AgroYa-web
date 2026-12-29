<?php

use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Notificaciones\Aplicacion\DispositivosPush;
use App\Dominios\Notificaciones\Aplicacion\EntregarNotificacion;
use App\Dominios\Notificaciones\Aplicacion\PreferenciasDeAvisos;
use App\Dominios\Notificaciones\Contratos\EnviadorDePush;
use App\Dominios\Notificaciones\Dominio\CanalPush;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;
use App\Dominios\Notificaciones\Dominio\MensajePush;
use App\Dominios\Notificaciones\Dominio\PerfilSonoroPush;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Canales de notificación por categoría y preferencias de aviso (ADR 0072): el mapeo completo tipo → categoría → canal y sonido,
 * las preferencias por rol, el interruptor general, el push callado con el aviso en la campana y la migración del valor viejo.
 */

uses(TestCase::class);

beforeEach(function () {
    app()->setLocale('es');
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

function categoriasMundo(): object
{
    Esquema::migrar(['create_plt_bitacoras_table', 'create_ntf_notificaciones_table', 'create_ntf_dispositivos_table', 'agrega_app_y_sesion_a_ntf_dispositivos', 'create_ntf_preferencias_avisos_table', 'create_sec_usuario_preferencias_table']);
    DB::table('ntf_notificaciones')->delete();
    DB::table('ntf_dispositivos')->delete();
    DB::table('ntf_preferencias_avisos')->delete();

    $enviador = new class implements EnviadorDePush
    {
        /** @var list<MensajePush> */
        public array $enviados = [];

        public function enviar(array $tokens, MensajePush $mensaje): array
        {
            $this->enviados[] = $mensaje;

            return [];
        }
    };
    app()->instance(EnviadorDePush::class, $enviador);
    app()->forgetInstance(DispositivosPush::class);
    app()->forgetInstance(EntregarNotificacion::class);

    return $enviador;
}

// ── El catálogo: todo tipo tiene categoría, canal y sonido ───────────────────

test('todo tipo de aviso tiene categoría y toda categoría se alimenta de al menos un tipo', function () {
    $usadas = [];

    foreach (TipoNotificacion::cases() as $tipo) {
        $usadas[CategoriaDeAviso::deTipo($tipo)->value] = true;
    }

    foreach (CategoriaDeAviso::cases() as $categoria) {
        expect($usadas)->toHaveKey($categoria->value)
            ->and($categoria->tipos())->not->toBeEmpty();
    }
});

test('cada categoría tiene canal de Android propio, perfil de sonido, rol y texto', function () {
    $canales = [];

    foreach (CategoriaDeAviso::cases() as $categoria) {
        $canales[] = $categoria->canalAndroid();

        expect($categoria->roles())->not->toBeEmpty()
            ->and($categoria->perfil()->sonidoApns())->toBeString()
            ->and(Lang::has($categoria->claveDeTitulo()))->toBeTrue("falta {$categoria->claveDeTitulo()}")
            ->and(Lang::has($categoria->claveDeDescripcion()))->toBeTrue("falta {$categoria->claveDeDescripcion()}");
    }

    expect($canales)->toHaveCount(count(array_unique($canales)));
});

test('un tipo de aviso que sale por push tiene su categoría, su categoría vieja y su texto', function () {
    foreach (TipoNotificacion::cases() as $tipo) {
        $canal = CanalPush::deTipo($tipo);

        expect(CategoriaDeAviso::saleComoPush($tipo))->toBe($canal !== null);

        if ($canal !== null) {
            expect(Lang::has("push.titulo.{$tipo->value}"))->toBeTrue("falta push.titulo.{$tipo->value}")
                ->and(Lang::has("push.cuerpo.{$tipo->value}"))->toBeTrue("falta push.cuerpo.{$tipo->value}");
        }
    }
});

test('los avisos de cuenta en espera, fuera de espera y documentos pendientes salen por push en el canal cuenta', function () {
    foreach ([TipoNotificacion::CuentaEnEspera, TipoNotificacion::CuentaFueraDeEspera, TipoNotificacion::DocumentosPendientes] as $tipo) {
        expect(CanalPush::deTipo($tipo))->toBe(CanalPush::Cuenta, $tipo->value)
            ->and(CategoriaDeAviso::deTipo($tipo))->toBe(CategoriaDeAviso::Cuenta, $tipo->value)
            ->and(CategoriaDeAviso::saleComoPush($tipo))->toBeTrue($tipo->value)
            ->and(CategoriaDeAviso::deTipo($tipo)->canalAndroid())->toBe('cuenta', $tipo->value)
            ->and(CategoriaDeAviso::deTipo($tipo)->perfil())->toBe(PerfilSonoroPush::Cuenta, $tipo->value);
    }
});

test('la edición de una solicitud ya sale por push, en cambios de solicitud', function () {
    expect(CanalPush::deTipo(TipoNotificacion::SolicitudEditada))->toBe(CanalPush::Ofertas)
        ->and(CategoriaDeAviso::deTipo(TipoNotificacion::SolicitudEditada))->toBe(CategoriaDeAviso::CambiosDeSolicitud);
});

test('el mapeo de tipos a categorías es el acordado', function (CategoriaDeAviso $categoria, array $tipos) {
    foreach ($tipos as $tipo) {
        expect(CategoriaDeAviso::deTipo($tipo))->toBe($categoria, $tipo->value);
    }
})->with([
    [CategoriaDeAviso::NuevasSolicitudes, [TipoNotificacion::NuevaSolicitudAbierta]],
    [CategoriaDeAviso::OfertasRecibidas, [TipoNotificacion::OfertaRecibida, TipoNotificacion::OfertaCreada, TipoNotificacion::OperadorNoDisponible]],
    [CategoriaDeAviso::EstadoDeMisOfertas, [TipoNotificacion::OfertaRechazada, TipoNotificacion::OfertaNoAdjudicada, TipoNotificacion::OfertaVencida, TipoNotificacion::OfertaRetirada, TipoNotificacion::OfertaRetiradaPorAutor]],
    [CategoriaDeAviso::CambiosDeSolicitud, [TipoNotificacion::PrecioCambiado, TipoNotificacion::SolicitudEditada, TipoNotificacion::SolicitudReabierta]],
    [CategoriaDeAviso::Adjudicacion, [TipoNotificacion::SolicitudAdjudicada, TipoNotificacion::SolicitudAsignada, TipoNotificacion::SolicitudReasignada]],
    [CategoriaDeAviso::Cancelaciones, [TipoNotificacion::SolicitudCancelada, TipoNotificacion::SolicitudSinProveedor]],
    [CategoriaDeAviso::Rescisiones, [TipoNotificacion::SolicitudRescindida, TipoNotificacion::RescisionMutuaPropuesta, TipoNotificacion::RescisionMutuaResuelta]],
    [CategoriaDeAviso::Mensajes, [TipoNotificacion::MensajeNuevo]],
    [CategoriaDeAviso::Trabajo, [TipoNotificacion::TrabajoIniciado, TipoNotificacion::ReprogramacionPropuesta, TipoNotificacion::SolicitudFinalizada, TipoNotificacion::CalificacionRegistrada]],
    [CategoriaDeAviso::Cuenta, [TipoNotificacion::SujetoAprobado, TipoNotificacion::DocumentoPorVencer, TipoNotificacion::RestriccionAplicada]],
    [CategoriaDeAviso::Soporte, [TipoNotificacion::TicketRespondido]],
]);

// ── Preferencias por rol ────────────────────────────────────────────────────

test('cada rol ve solo las categorías que le aplican y todas encendidas por defecto', function () {
    categoriasMundo();
    $preferencias = app(PreferenciasDeAvisos::class);

    $cliente = $preferencias->de(10, CategoriaDeAviso::ROL_CLIENTE);
    $operador = $preferencias->de(10, CategoriaDeAviso::ROL_OPERADOR);
    $idsCliente = array_column($cliente['categorias'], 'id');
    $idsOperador = array_column($operador['categorias'], 'id');

    expect($cliente['general'])->toBeTrue()
        ->and($idsCliente)->not->toContain('nuevas_solicitudes')->toContain('ofertas_recibidas', 'mensajes', 'cuenta')
        ->and($idsOperador)->toContain('nuevas_solicitudes', 'mensajes', 'cuenta')
        ->and(array_unique(array_column([...$cliente['categorias'], ...$operador['categorias']], 'activo')))->toBe([true])
        ->and($cliente['categorias'][0])->toHaveKeys(['id', 'titulo', 'descripcion', 'activo', 'ignora_general'])
        ->and(collect($operador['categorias'])->firstWhere('id', 'cuenta')['ignora_general'])->toBeTrue();
});

test('guardar cambia solo lo enviado y se conserva entre lecturas', function () {
    categoriasMundo();
    $preferencias = app(PreferenciasDeAvisos::class);

    $preferencias->guardar(10, CategoriaDeAviso::ROL_CLIENTE, null, ['cancelaciones' => false]);
    $preferencias->guardar(10, CategoriaDeAviso::ROL_CLIENTE, null, ['rescisiones' => false]);
    $despues = $preferencias->guardar(10, CategoriaDeAviso::ROL_CLIENTE, false, ['cancelaciones' => true]);
    $activos = collect($despues['categorias'])->pluck('activo', 'id');

    expect($despues['general'])->toBeFalse()
        ->and($activos['cancelaciones'])->toBeTrue()
        ->and($activos['rescisiones'])->toBeFalse()
        ->and($activos['mensajes'])->toBeTrue()
        ->and(DB::table('ntf_preferencias_avisos')->where('usuario_id', 10)->count())->toBe(1);
});

// ── El push respeta las preferencias; la campana no ─────────────────────────

test('una categoría apagada no sale por push pero el aviso queda en la campana; las demás siguen sonando', function () {
    $enviador = categoriasMundo();
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');
    app(PreferenciasDeAvisos::class)->guardar(10, CategoriaDeAviso::ROL_OPERADOR, null, ['cancelaciones' => false]);

    event(new AvisoDeNegociacion('solicitud_cancelada', 'solicitud_cancelada:1', ['solicitud' => 1], 1, [10]));
    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:2', ['solicitud' => 1], 1, [10]));

    expect(DB::table('ntf_notificaciones')->where('usuario_id', 10)->pluck('tipo')->all())->toContain('solicitud_cancelada', 'mensaje_nuevo')
        ->and($enviador->enviados)->toHaveCount(1)
        ->and($enviador->enviados[0]->datos['tipo'])->toBe('mensaje_nuevo')
        ->and($enviador->enviados[0]->datos['categoria'])->toBe('mensajes')
        ->and($enviador->enviados[0]->datos['canal'])->toBe('mensajes')
        ->and($enviador->enviados[0]->categoria)->toBe(CategoriaDeAviso::Mensajes);
});

test('con el interruptor general apagado no suena nada salvo la cuenta, y la cuenta se apaga con su propio interruptor', function () {
    $enviador = categoriasMundo();
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');
    $preferencias = app(PreferenciasDeAvisos::class);
    $preferencias->guardar(10, CategoriaDeAviso::ROL_CLIENTE, false, []);

    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:3', ['solicitud' => 1], 1, [10]));
    event(new AvisoDeNegociacion('oferta_recibida', 'oferta_recibida:3', ['solicitud' => 1], 1, [10]));

    expect($enviador->enviados)->toBe([])
        ->and(DB::table('ntf_notificaciones')->where('usuario_id', 10)->count())->toBe(2)
        ->and($preferencias->permitePush(10, TipoNotificacion::SujetoAprobado))->toBeTrue()
        ->and($preferencias->permitePush(10, TipoNotificacion::TicketRespondido))->toBeFalse();

    $preferencias->guardar(10, CategoriaDeAviso::ROL_CLIENTE, null, ['cuenta' => false]);
    expect($preferencias->permitePush(10, TipoNotificacion::SujetoAprobado))->toBeFalse();

    $preferencias->guardar(10, CategoriaDeAviso::ROL_CLIENTE, true, ['cuenta' => true]);
    expect($preferencias->permitePush(10, TipoNotificacion::TicketRespondido))->toBeTrue();
});

test('sin preferencias guardadas todo sale por push', function () {
    $enviador = categoriasMundo();
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');

    event(new AvisoDeNegociacion('solicitud_cancelada', 'solicitud_cancelada:9', ['solicitud' => 1], 1, [10]));

    expect($enviador->enviados)->toHaveCount(1)
        ->and($enviador->enviados[0]->categoria)->toBe(CategoriaDeAviso::Cancelaciones);
});

// ── El horario de silencio vive en el servidor (ADR 0099, B) ────────────────

test('el horario de silencio nace apagado, se guarda parcial en hora de La Paz y cruza la medianoche', function () {
    categoriasMundo();
    $preferencias = app(PreferenciasDeAvisos::class);

    expect($preferencias->de(10, CategoriaDeAviso::ROL_OPERADOR)['silencio'])->toBe(['activo' => false, 'desde' => '22:00', 'hasta' => '06:00', 'zona' => 'America/La_Paz'])
        ->and($preferencias->enSilencio(10))->toBeFalse();

    $guardado = $preferencias->guardar(10, CategoriaDeAviso::ROL_OPERADOR, null, [], ['activo' => true, 'desde' => '21:30']);
    expect($guardado['silencio'])->toBe(['activo' => true, 'desde' => '21:30', 'hasta' => '06:00', 'zona' => 'America/La_Paz']);

    // 21:30 a 06:00 de La Paz (UTC-4): 02:00 UTC es 22:00 en La Paz (dentro); 12:00 UTC es 08:00 (fuera).
    expect($preferencias->enSilencio(10, Carbon::parse('2026-12-18 02:00:00', 'UTC')))->toBeTrue()
        ->and($preferencias->enSilencio(10, Carbon::parse('2026-12-18 09:59:00', 'UTC')))->toBeTrue()
        ->and($preferencias->enSilencio(10, Carbon::parse('2026-12-18 10:00:00', 'UTC')))->toBeFalse()
        ->and($preferencias->enSilencio(10, Carbon::parse('2026-12-18 12:00:00', 'UTC')))->toBeFalse();

    $preferencias->guardar(10, CategoriaDeAviso::ROL_OPERADOR, null, ['mensajes' => false]);
    expect($preferencias->silencio(10)['desde'])->toBe('21:30');
});

test('en silencio no sale push pero el aviso queda en la campana; lo crítico sigue sonando', function () {
    $enviador = categoriasMundo();
    app(DispositivosPush::class)->registrar(10, 'tok', 'android');
    $preferencias = app(PreferenciasDeAvisos::class);
    $preferencias->guardar(10, CategoriaDeAviso::ROL_OPERADOR, null, [], ['activo' => true, 'desde' => '00:00', 'hasta' => '23:59']);
    Carbon::setTestNow(Carbon::parse('2026-12-18 15:00:00', 'UTC'));

    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:20', ['solicitud' => 1], 1, [10]));

    expect($enviador->enviados)->toBe([])
        ->and(DB::table('ntf_notificaciones')->where('usuario_id', 10)->where('tipo', 'mensaje_nuevo')->count())->toBe(1)
        ->and($preferencias->permitePush(10, TipoNotificacion::SujetoAprobado))->toBeTrue();

    $preferencias->guardar(10, CategoriaDeAviso::ROL_OPERADOR, null, [], ['activo' => false]);
    event(new AvisoDeNegociacion('mensaje_nuevo', 'mensaje_nuevo:21', ['solicitud' => 1], 1, [10]));

    expect($enviador->enviados)->toHaveCount(1);
    Carbon::setTestNow();
});

// ── La migración del valor viejo ────────────────────────────────────────────

test('la migración conserva el nuevas_solicitudes apagado como categoría apagada', function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_neg_preferencias_table']);
    DB::table('neg_preferencias')->delete();
    Schema::dropIfExists('ntf_preferencias_avisos');
    DB::table('neg_preferencias')->insert([
        ['usuario_id' => 21, 'nuevas_solicitudes' => false, 'created_at' => now(), 'updated_at' => now()],
        ['usuario_id' => 22, 'nuevas_solicitudes' => true, 'created_at' => now(), 'updated_at' => now()],
    ]);

    Esquema::migrar(['create_ntf_preferencias_avisos_table']);
    $preferencias = app(PreferenciasDeAvisos::class);

    expect(DB::table('ntf_preferencias_avisos')->pluck('usuario_id')->map(fn ($id): int => (int) $id)->all())->toBe([21])
        ->and($preferencias->categoriaEncendida(21, 'nuevas_solicitudes'))->toBeFalse()
        ->and($preferencias->categoriaEncendida(22, 'nuevas_solicitudes'))->toBeTrue()
        ->and($preferencias->permitePush(21, TipoNotificacion::NuevaSolicitudAbierta))->toBeFalse()
        ->and($preferencias->permitePush(21, TipoNotificacion::MensajeNuevo))->toBeTrue();
});
