<?php

use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Broadcast\AvisosDeSolicitudRetirados;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\Notificacion;
use App\Dominios\Notificaciones\Infraestructura\Jobs\EnviarPushDeAviso;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/*
 * Una solicitud que deja de ser ofertable retira de la bandeja de todos el aviso «nueva solicitud abierta»
 * (y solo ese), y avisa en vivo, en silencio, a quienes lo tenían. Contra el esquema real en SQLite.
 */

uses(TestCase::class);

function retiroEsquema(): void
{
    Schema::disableForeignKeyConstraints();
    static $instancias = [];

    foreach (['create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table', 'create_ntf_notificaciones_table'] as $nombre) {
        $archivos = glob(database_path("migrations/*_{$nombre}.php")) ?: [];
        $instancias[$archivos[0]] ??= require $archivos[0];
        $instancias[$archivos[0]]->up();
    }
}

function retiroCuenta(): int
{
    static $n = 0;
    $n++;

    return DB::table('sec_usuarios')->insertGetId([
        'name' => "Cuenta {$n}", 'username' => "retiro.{$n}", 'password' => 'x', 'type' => TipoUsuario::Interno->value,
        'state' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function retiroAviso(int $usuario, TipoNotificacion $tipo, int $solicitud): Notificacion
{
    return Notificacion::create([
        'usuario_id' => $usuario, 'tipo' => $tipo, 'clave_evento' => "{$tipo->value}:{$solicitud}",
        'parametros' => [], 'recurso_tipo' => RecursoNotificable::Solicitud, 'recurso_id' => $solicitud,
    ]);
}

function retiroHecho(int $solicitud, string $estado, array $usuarios = []): void
{
    event(new EstadoDeSolicitudCambio($solicitud, 'solicitud_adjudicada', $estado, false, $usuarios, now()->toIso8601String()));
}

beforeEach(function () {
    retiroEsquema();
    Queue::fake();
});

test('al dejar de ser ofertable se retira el aviso de nueva solicitud de todos y baja no_leidas', function (string $estado) {
    Event::fake([AvisosDeSolicitudRetirados::class])->except([EstadoDeSolicitudCambio::class]);
    [$a, $b, $c] = [retiroCuenta(), retiroCuenta(), retiroCuenta()];
    retiroAviso($a, TipoNotificacion::NuevaSolicitudAbierta, 5);
    retiroAviso($b, TipoNotificacion::NuevaSolicitudAbierta, 5);
    retiroAviso($b, TipoNotificacion::OfertaRecibida, 5);            // negociación de la misma solicitud: queda
    retiroAviso($a, TipoNotificacion::NuevaSolicitudAbierta, 6);     // otra solicitud: queda
    retiroAviso($c, TipoNotificacion::NuevaSolicitudAbierta, 6);     // quien no tenía la 5: no se avisa

    retiroHecho(5, $estado);

    expect(Notificacion::query()->deUsuario($a)->sinLeer()->count())->toBe(1)
        ->and(Notificacion::query()->deUsuario($b)->sinLeer()->pluck('tipo')->all())->toBe([TipoNotificacion::OfertaRecibida])
        ->and(Notificacion::query()->deUsuario($c)->sinLeer()->count())->toBe(1);

    Event::assertDispatched(AvisosDeSolicitudRetirados::class, function (AvisosDeSolicitudRetirados $e) use ($a, $b): bool {
        $canales = array_map(fn ($canal) => $canal->name, $e->broadcastOn());

        return $e->solicitudId === 5 && $e->broadcastAs() === 'avisos.retirados'
            && $canales === ["private-usuario.{$a}", "private-usuario.{$b}"]
            && array_keys($e->broadcastWith()) === ['solicitud_id', 'ocurrido_en'];
    });
    Queue::assertNotPushed(EnviarPushDeAviso::class);
})->with(['en_acuerdo', 'adjudicada', 'cancelada']);

test('mientras la solicitud sigue ofertable no se retira nada ni se emite', function (string $estado) {
    Event::fake([AvisosDeSolicitudRetirados::class])->except([EstadoDeSolicitudCambio::class]);
    $a = retiroCuenta();
    retiroAviso($a, TipoNotificacion::NuevaSolicitudAbierta, 5);

    retiroHecho(5, $estado);

    expect(Notificacion::query()->deUsuario($a)->sinLeer()->count())->toBe(1);
    Event::assertNotDispatched(AvisosDeSolicitudRetirados::class);
})->with(['abierta', 'con_ofertas']);

test('si nadie tenía el aviso no se emite el evento en vivo', function () {
    Event::fake([AvisosDeSolicitudRetirados::class])->except([EstadoDeSolicitudCambio::class]);

    retiroHecho(9, 'cancelada');

    Event::assertNotDispatched(AvisosDeSolicitudRetirados::class);
});
