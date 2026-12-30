<?php

use App\Dominios\Compartido\Aplicacion\GuardarConfiguracion;
use App\Dominios\Flota\Contratos\Eventos\DronEnviadoARevision;
use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatAbierto;
use App\Dominios\Notificaciones\Aplicacion\EntregarNotificacion;
use App\Dominios\Notificaciones\Contratos\LecturaDestinatariosDeAvisosPorCorreo;
use App\Dominios\Notificaciones\Infraestructura\Correo\AvisoAlAdministrador;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\CorreoPendiente;
use App\Dominios\Notificaciones\Infraestructura\Eloquent\Notificacion;
use App\Dominios\Notificaciones\Infraestructura\Jobs\EnviarCorreoAlAdministrador;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoAbierto;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoConRespuesta;
use App\Dominios\Seguridad\Contratos\Eventos\CambioDeDatosSolicitado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Contratos\Eventos\ClienteRegistrado;
use App\Dominios\Soporte\Contratos\Eventos\TicketConRespuesta;
use App\Dominios\Soporte\Contratos\Eventos\TicketCreado;
use App\Dominios\Soporte\Contratos\Eventos\TicketReabierto;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/*
 * ADR 0110: el correo al buzón administrativo es un canal más del motor de avisos. Esquema real en SQLite; los eventos que
 * otros módulos también escuchan se entregan por el caso de uso, sin sus otros oyentes.
 */

uses(TestCase::class);

beforeEach(function () {
    Schema::disableForeignKeyConstraints();

    foreach ([
        'create_plt_bitacoras_table', 'create_plt_configuraciones_table', 'create_sec_usuarios_table', 'create_sec_roles_table',
        'create_sec_usuario_roles_table', 'create_sec_usuario_preferencias_table', 'create_sec_permisos_table', 'create_sec_rol_permisos_table',
        'crea_sec_cuentas_revision', 'create_ntf_notificaciones_table', 'create_ntf_correos_administrador_table',
        'create_ntf_preferencias_avisos_table', 'agrega_silencio_a_ntf_preferencias_avisos',
        'create_sop_tickets_table', 'permite_tickets_de_soporte_desde_la_web',
    ] as $nombre) {
        static $instancias = [];
        $archivo = (glob(database_path("migrations/*_{$nombre}.php")) ?: [])[0];
        $instancias[$archivo] ??= require $archivo;
        $instancias[$archivo]->up();
    }

    $this->rol = DB::table('sec_roles')->insertGetId(['name' => 'administrador', 'description' => 'a', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->admin = correoCuenta(['email' => 'admin@ejemplo.test']);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $this->admin->id, 'rol_id' => $this->rol, 'created_at' => now(), 'updated_at' => now()]);
    $this->persona = correoCuenta(['name' => 'Ana Prueba', 'email' => 'ana@ejemplo.test', 'tipo_cuenta' => 'cliente']);

    Notification::fake();
});

/** @param  array<string, mixed>  $extra */
function correoCuenta(array $extra = []): SecUser
{
    static $secuencia = 0;
    $secuencia++;

    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => "Cuenta {$secuencia}", 'username' => "correo.{$secuencia}", 'password' => 'no-se-usa', 'type' => 'interno',
        'state' => true, 'created_at' => now(), 'updated_at' => now(), ...$extra,
    ]);

    return SecUser::query()->findOrFail($id);
}

function correoEntregar(object $evento): void
{
    app(EntregarNotificacion::class)->ejecutar($evento);
}

/** @return list<array{aviso: AvisoAlAdministrador, destinos: array<int, string>}> */
function correosEnviados(): array
{
    $enviados = [];
    Notification::assertSentOnDemand(AvisoAlAdministrador::class, function (AvisoAlAdministrador $aviso, array $canales, object $destino) use (&$enviados): bool {
        $enviados[] = ['aviso' => $aviso, 'destinos' => (array) $destino->routes['mail']];

        return true;
    });

    return $enviados;
}

test('cada disparador manda un correo a los administradores activos con un botón al panel', function (Closure $evento, string $asunto) {
    correoEntregar($evento($this->persona->id));

    $enviados = correosEnviados();

    expect($enviados)->toHaveCount(1)
        ->and($enviados[0]['aviso']->asunto)->toContain($asunto)
        ->and($enviados[0]['aviso']->enlace)->toContain('/panel/')
        ->and($enviados[0]['destinos'])->toBe(['admin@ejemplo.test']);
})->with([
    'cliente' => [fn (int $u) => new ClienteRegistrado(1, $u), 'Nuevo cliente registrado'],
    'operador' => [fn (int $u) => new ProveedorRegistrado(1, 'Ana Prueba', 'independiente', $u), 'Nuevo operador registrado'],
    'documento' => [fn (int $u) => new DocumentosDeSujetoActualizados('cliente', 1, $u), 'Documentos por revisar'],
    'dron' => [fn (int $u) => new DronEnviadoARevision(3, $u), 'Dron por revisar'],
    'cambio de datos' => [fn (int $u) => new CambioDeDatosSolicitado(2, $u), 'Cambio de datos'],
    'ticket' => [fn (int $u) => new TicketCreado(7, 'otro', 'cliente'), 'Ticket nuevo #7'],
    'respuesta de ticket' => [fn (int $u) => new TicketConRespuesta(7, 2), 'Respuesta en el ticket #7'],
    'reclamo' => [fn (int $u) => new ReclamoAbierto(4, 9, 'cliente', 'otro', []), 'Reclamo nuevo #4'],
    'respuesta de reclamo' => [fn (int $u) => new ReclamoConRespuesta(4, 5, $u), 'Respuesta en el reclamo #4'],
    'reporte del chat' => [fn (int $u) => new ReporteDelChatAbierto(1, 9, $u), 'reporte del chat'],
]);

test('varios envíos a revisión de una cuenta salen en un solo correo', function () {
    Queue::fake();

    foreach ([1, 2, 3] as $envio) {
        correoEntregar(new DocumentosDeSujetoActualizados('cliente', 1, $this->persona->id));
    }

    Queue::assertPushed(EnviarCorreoAlAdministrador::class, 1);
    Queue::assertPushed(EnviarCorreoAlAdministrador::class, fn (EnviarCorreoAlAdministrador $job): bool => $job->delay !== null);

    app()->call([new EnviarCorreoAlAdministrador("revision:{$this->persona->id}"), 'handle']);
    app()->call([new EnviarCorreoAlAdministrador("revision:{$this->persona->id}"), 'handle']);

    $enviados = correosEnviados();

    expect($enviados)->toHaveCount(1)
        ->and($enviados[0]['aviso']->quien)->toBe('Ana Prueba envió 3 documentos a revisión.')
        ->and(Notificacion::query()->count())->toBeLessThan(3);
});

test('el registro sale de inmediato y el mismo hecho repetido no repite el correo', function () {
    Queue::fake();

    correoEntregar(new ClienteRegistrado(1, $this->persona->id));
    correoEntregar(new ClienteRegistrado(1, $this->persona->id));

    Queue::assertPushed(EnviarCorreoAlAdministrador::class, 1);
    Queue::assertPushed(EnviarCorreoAlAdministrador::class, fn (EnviarCorreoAlAdministrador $job): bool => $job->delay === null);
});

test('los correos configurados mandan sobre los administradores', function () {
    app(GuardarConfiguracion::class)->ejecutar('correo', ['correo.avisos_destinatarios' => 'uno@ejemplo.test, dos@ejemplo.test']);

    correoEntregar(new ClienteRegistrado(1, $this->persona->id));

    expect(correosEnviados()[0]['destinos'])->toBe(['uno@ejemplo.test', 'dos@ejemplo.test']);
});

test('con el interruptor apagado no sale ningún correo', function () {
    app(GuardarConfiguracion::class)->ejecutar('correo', ['correo.avisos_activos' => '0']);

    correoEntregar(new ClienteRegistrado(1, $this->persona->id));

    Notification::assertNothingSent();
    expect(Notificacion::query()->count())->toBe(1);
});

test('las cuentas de revisión de las tiendas no generan correos', function () {
    DB::table('sec_cuentas_revision')->insert(['correo' => 'ana@ejemplo.test', 'app' => 'cliente', 'codigo' => '482913', 'ingresos' => 0, 'created_at' => now(), 'updated_at' => now()]);

    correoEntregar(new ClienteRegistrado(1, $this->persona->id));

    Notification::assertNothingSent();
});

test('lo que el personal carga desde el panel no genera correo', function () {
    Auth::guard('interno')->setUser($this->admin);

    correoEntregar(new DocumentosDeSujetoActualizados('cliente', 1, $this->admin->id));

    Notification::assertNothingSent();
});

test('el cuerpo no lleva datos de contacto ni archivos', function () {
    DB::table('sec_usuarios')->where('id', $this->persona->id)->update(['telefono' => '+59170000000']);

    correoEntregar(new DocumentosDeSujetoActualizados('cliente', 1, $this->persona->id));

    $aviso = correosEnviados()[0]['aviso'];
    $correo = $aviso->toMail(new stdClass);

    expect((string) $correo->render())->not->toContain('70000000')->not->toContain('ana@ejemplo.test')->not->toContain('/archivo')
        ->and($correo->attachments)->toBe([])
        ->and($correo->rawAttachments)->toBe([]);
});

test('un fallo del correo no rompe el registro y el reintento envía uno solo', function () {
    Exceptions::fake();
    Notification::swap(app(ChannelManager::class));
    app()->forgetInstance(ChannelManager::class);
    Notification::clearResolvedInstances();
    config(['mail.default' => 'no-existe']);

    event(new ClienteRegistrado(1, $this->persona->id));

    Exceptions::assertReported(InvalidArgumentException::class);
    expect(Notificacion::query()->count())->toBe(1)
        ->and(CorreoPendiente::query()->whereNull('enviado_en')->count())->toBe(1);

    Notification::fake();
    app()->call([new EnviarCorreoAlAdministrador(CorreoPendiente::query()->value('grupo')), 'handle']);

    expect(correosEnviados())->toHaveCount(1);
});

test('un envío de documentos y de un dron sale en un correo que separa cada cosa y lleva a la ficha de la cuenta', function () {
    Queue::fake();

    foreach ([1, 2, 3] as $envio) {
        correoEntregar(new DocumentosDeSujetoActualizados('cliente', 1, $this->persona->id));
    }
    correoEntregar(new DronEnviadoARevision(3, $this->persona->id));
    correoEntregar(new DronEnviadoARevision(3, $this->persona->id));

    app()->call([new EnviarCorreoAlAdministrador("revision:{$this->persona->id}"), 'handle']);

    $aviso = correosEnviados()[0]['aviso'];

    expect($aviso->asunto)->toBe('Por revisar: Ana Prueba')
        ->and($aviso->quien)->toBe('Ana Prueba envió 3 documentos y un dron a revisión.')
        ->and($aviso->enlace)->toBe(route('panel.cuentas.clientes.show', 1));
});

test('con un solo tipo de envío el botón va directo a su pantalla', function () {
    correoEntregar(new DronEnviadoARevision(3, $this->persona->id));

    expect(correosEnviados()[0]['aviso']->enlace)->toBe(route('panel.cuentas.drones.show', 3));
});

test('ningún correo de la plantilla lleva texto en inglés', function () {
    app()->setLocale('es');
    correoEntregar(new ClienteRegistrado(1, $this->persona->id));

    $html = (string) correosEnviados()[0]['aviso']->toMail(new stdClass)->render();

    expect($html)->toContain('Todos los derechos reservados.')->toContain('copia y pega este enlace')
        ->not->toContain('All rights reserved')->not->toContain('trouble clicking')->not->toContain('Regards');
});

test('sin nadie a quien escribir queda pendiente y al configurar un correo sale solo lo de las últimas 24 horas', function () {
    DB::table('sec_usuarios')->where('id', $this->admin->id)->update(['email' => null]);
    correoEntregar(new ClienteRegistrado(1, $this->persona->id));
    correoEntregar(new ClienteRegistrado(2, $this->persona->id));

    Notification::assertNothingSent();
    expect(CorreoPendiente::query()->whereNull('enviado_en')->count())->toBe(2)
        ->and(app(LecturaDestinatariosDeAvisosPorCorreo::class)->alguienLosRecibe())->toBeFalse();

    DB::table('ntf_correos_administrador')->where('recurso_id', 1)->update(['created_at' => now()->subHours(25)]);
    app(GuardarConfiguracion::class)->ejecutar('correo', ['correo.avisos_destinatarios' => 'uno@ejemplo.test']);
    $this->travel(11)->minutes();

    $this->artisan('notificaciones:reintentar-correos-administrador')->assertSuccessful();
    $this->artisan('notificaciones:reintentar-correos-administrador')->assertSuccessful();

    expect(correosEnviados())->toHaveCount(1)
        ->and(app(LecturaDestinatariosDeAvisosPorCorreo::class)->alguienLosRecibe())->toBeTrue();
});

test('la tarea programada retoma lo que el correo caído no envió, sin duplicar', function () {
    Queue::fake();
    correoEntregar(new ClienteRegistrado(1, $this->persona->id));

    $this->artisan('notificaciones:reintentar-correos-administrador')->assertSuccessful();
    Queue::assertPushed(EnviarCorreoAlAdministrador::class, 1);

    $grupo = (string) CorreoPendiente::query()->value('grupo');
    app()->call([new EnviarCorreoAlAdministrador($grupo), 'handle']);
    app()->call([new EnviarCorreoAlAdministrador($grupo), 'handle']);

    expect(correosEnviados())->toHaveCount(1);
});

test('cada reapertura de un ticket manda su correo y repetir el mismo hecho no', function () {
    correoEntregar(new TicketReabierto(7, 11, $this->persona->id));
    correoEntregar(new TicketReabierto(7, 11, $this->persona->id));
    correoEntregar(new TicketReabierto(7, 12, $this->persona->id));

    $enviados = correosEnviados();

    expect($enviados)->toHaveCount(2)
        ->and($enviados[0]['aviso']->asunto)->toBe('Ticket reabierto #7')
        ->and($enviados[0]['aviso']->quien)->toBe('Ana Prueba reabrió su ticket de soporte.')
        ->and($enviados[0]['aviso']->accion)->toBe('Atiende el ticket.')
        ->and($enviados[0]['aviso']->enlace)->toBe(route('panel.soporte.show', 7))
        ->and(Notificacion::query()->count())->toBe(2);
});

test('con los avisos desactivados la reapertura solo queda en la campana', function () {
    app(GuardarConfiguracion::class)->ejecutar('correo', ['correo.avisos_activos' => '0']);

    correoEntregar(new TicketReabierto(7, 11, $this->persona->id));

    Notification::assertNothingSent();
    expect(Notificacion::query()->count())->toBe(1);
});
