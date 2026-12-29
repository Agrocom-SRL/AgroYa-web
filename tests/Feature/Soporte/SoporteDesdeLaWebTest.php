<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Notificaciones\Aplicacion\EnviarCorreosPendientesAlAdministrador;
use App\Dominios\Notificaciones\Infraestructura\Correo\AvisoAlAdministrador;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Soporte\Aplicacion\CerrarTicket;
use App\Dominios\Soporte\Aplicacion\ReabrirTicket;
use App\Dominios\Soporte\Contratos\Eventos\TicketCreado;
use App\Dominios\Soporte\Contratos\Eventos\TicketRespondido;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use App\Dominios\Soporte\Infraestructura\Jobs\EnviarRespuestaDeTicketWeb;
use App\Dominios\Soporte\Infraestructura\Notificaciones\RespuestaDeTicketWeb;
use Database\Seeders\Catalogo\SecMenuSeeder;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;

/*
 * Formulario público de `/soporte` (ADR 0112): sin sesión, contra abuso, sin revelar cuentas, y su atención en el panel.
 */

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();
    Queue::fake();
    Notification::fake();

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_menus_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_notificaciones_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sop_tickets_table',
        'create_sop_mensajes_table',
        'create_sop_adjuntos_table',
        'create_sop_ticket_cambios_estado_table',
        'create_ntf_correos_administrador_table',
        'permite_tickets_de_soporte_desde_la_web',
    ]);

    foreach (['sop_ticket_cambios_estado', 'sop_adjuntos', 'sop_mensajes', 'sop_tickets', 'ntf_notificaciones', 'sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_menus', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();
    (new SecMenuSeeder)->run();

    $this->rosa = webCuenta('rosa', 'cliente', 'cliente');
    DB::table('sec_usuarios')->where('id', $this->rosa->id)->update(['email' => 'rosa@example.com', 'telefono' => '+59170012345']);
    $this->admin = webCuenta('ana.panel', 'panel', 'administrador');

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return $request->user('interno')?->tienePermisoEnRol($codigoPermiso, (int) $request->session()->get('sec_rol_activo_id')) ?? false;
        }

        public function cascara(Request $request): array
        {
            return [
                'menu' => [], 'roles' => collect(), 'rolActivoId' => (int) $request->session()->get('sec_rol_activo_id'),
                'activeRoleLabel' => 'Administrador', 'userName' => 'Prueba', 'tema' => 'light', 'zonaHoraria' => null,
                'notifications' => [], 'menuBadges' => [], 'version' => 'prueba',
            ];
        }

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function primerDestinoVisible(Request $request): string
        {
            return '/panel';
        }
    });

    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class]);
});

function webCuenta(string $username, string $tipoCuenta, string $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => $tipoCuenta, 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert([
        'usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return SecUser::query()->findOrFail($id);
}

function webSello(int $hace = 30): string
{
    return Crypt::encryptString((now()->getTimestamp() - $hace).'|'.Str::uuid());
}

/** Un ticket web cerrado en la fecha dada. */
function webCerrado(Carbon $cerrado): Ticket
{
    webEnviar()->assertSessionHasNoErrors();
    $ticket = Ticket::query()->latest('id')->firstOrFail();
    app(CerrarTicket::class)->comoSoporte(DB::table('sec_usuarios')->where('username', 'ana.panel')->value('id'), $ticket->id);
    DB::table('sop_tickets')->where('id', $ticket->id)->update(['cerrado_en' => $cerrado]);
    RateLimiter::clear('soporte-web|'.sha1('ip:127.0.0.1'));
    RateLimiter::clear('soporte-web|'.sha1('juan@example.com'));

    return $ticket->refresh();
}

/** @param  array<string, mixed>  $extra */
function webEnviar(array $extra = [])
{
    return test()->post('/soporte', [
        'nombre' => 'Juan Pérez', 'correo' => 'juan@example.com', 'celular' => '', 'tipo' => 'problema_app',
        'mensaje' => 'La app no abre desde ayer.', 'inicio' => webSello(),
        ...$extra,
    ]);
}

function webPanel(object $prueba, SecUser $cuenta): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', 'administrador')->value('id')]);
}

it('crea un ticket desde la web, sin cuenta, y emite TicketCreado', function () {
    Event::fake([TicketCreado::class]);

    webEnviar()->assertRedirect(route('sitio.soporte').'#escribir')->assertSessionHas('ticket_web.via', 'correo');

    $ticket = Ticket::query()->sole();
    expect($ticket->usuario_id)->toBeNull()
        ->and($ticket->app)->toBe('web')
        ->and($ticket->categoria->value)->toBe('problema_tecnico')
        ->and($ticket->contacto_correo)->toBe('juan@example.com')
        ->and(DB::table('sop_ticket_cambios_estado')->value('actor_usuario_id'))->toBeNull();
    Event::assertDispatched(TicketCreado::class, fn (TicketCreado $e) => $e->app === 'web' && $e->ticketId === $ticket->id);
});

it('la campana del administrador recibe el ticket sin cuenta', function () {
    webEnviar(['correo' => '', 'celular' => '700 99999', 'tipo' => 'queja'])->assertSessionHas('ticket_web.via', 'celular');

    expect(Ticket::query()->sole()->contacto_celular)->toBe('+59170099999')
        ->and(Ticket::query()->sole()->categoria->value)->toBe('queja')
        ->and(DB::table('ntf_notificaciones')->where('tipo', 'ticket_creado')->where('usuario_id', $this->admin->id)->count())->toBe(1);
});

it('exige correo o celular y conserva lo escrito', function () {
    webEnviar(['correo' => ''])->assertSessionHasErrors(['correo', 'celular'])->assertSessionHasInput('mensaje', 'La app no abre desde ayer.');
    webEnviar(['correo' => '', 'celular' => '123'])->assertSessionHasErrors('celular');
    webEnviar(['mensaje' => 'corto'])->assertSessionHasErrors('mensaje');
    expect(Ticket::query()->count())->toBe(0);
});

it('da la misma confirmación a la trampa sin crear ticket', function () {
    webEnviar(['sitio_web' => 'http://spam'])->assertSessionHas('ticket_web.numero', 1)->assertSessionHasNoErrors();
    expect(Ticket::query()->count())->toBe(0);
});

it('rechaza un llenado instantáneo o sin sello', function (string $sello) {
    webEnviar(['inicio' => $sello === 'ahora' ? webSello(0) : $sello])->assertSessionHasErrors('envio');
    expect(Ticket::query()->count())->toBe(0);
})->with(['ahora', 'falso']);

it('limita los envíos por IP y por contacto', function () {
    foreach (range(1, 3) as $i) {
        webEnviar(['correo' => "a{$i}@example.com"])->assertSessionHasNoErrors();
    }
    webEnviar(['correo' => 'otro@example.com'])->assertSessionHasErrors('envio');

    test()->withServerVariables(['REMOTE_ADDR' => '10.0.0.9']);
    foreach (range(1, 2) as $i) {
        webEnviar(['correo' => 'a1@example.com'])->assertSessionHasNoErrors();
    }
    test()->withServerVariables(['REMOTE_ADDR' => '10.0.0.10']);
    webEnviar(['correo' => 'a1@example.com'])->assertSessionHasErrors('envio');
    expect(Ticket::query()->count())->toBe(5);
});

it('no revela si el contacto tiene cuenta', function () {
    webEnviar(['correo' => 'rosa@example.com']);
    $conCuenta = session('ticket_web');
    webEnviar(['correo' => 'nadie@example.com']);
    $sinCuenta = session('ticket_web');

    expect(array_keys($conCuenta))->toBe(array_keys($sinCuenta))
        ->and($conCuenta['via'])->toBe($sinCuenta['via'])
        ->and(Ticket::query()->whereNotNull('usuario_id')->count())->toBe(0);
});

it('escapa el HTML en el formulario, en el panel y en el correo', function () {
    $malo = '<script>alert(1)</script> y más texto';
    webEnviar(['nombre' => $malo, 'mensaje' => $malo]);
    $ticket = Ticket::query()->sole();

    webPanel($this, $this->admin);
    $this->get("/panel/soporte/{$ticket->id}")->assertOk()->assertDontSee('<script>alert(1)', false);
    $this->get('/panel/soporte')->assertOk()->assertDontSee('<script>alert(1)', false);

    $html = view('soporte::correos.respuesta', ['ticketId' => 1, 'nombre' => $malo, 'texto' => $malo])->render();
    expect($html)->not->toContain('<script>alert');
});

it('el panel muestra el contacto y la posible cuenta, y responde por correo', function () {
    webEnviar(['correo' => 'ROSA@example.com']);
    $ticket = Ticket::query()->sole();
    webPanel($this, $this->admin);

    $this->get("/panel/soporte/{$ticket->id}")->assertOk()->assertSee('Contacto (sin verificar)')->assertSee('Podría ser')->assertSee('Rosa');

    Event::fake([TicketRespondido::class]);
    $this->post("/panel/soporte/{$ticket->id}/mensajes", ['texto' => 'Actualiza la app.'])->assertSessionHasNoErrors();

    $trabajo = Queue::pushed(EnviarRespuestaDeTicketWeb::class)->sole();
    expect(serialize($trabajo))->not->toContain('rosa@example.com')->not->toContain('Actualiza la app');
    $trabajo->handle();

    Notification::assertSentOnDemand(RespuestaDeTicketWeb::class, fn (RespuestaDeTicketWeb $n, array $canales, AnonymousNotifiable $a) => $a->routes['mail'] === 'rosa@example.com' && $n->texto === 'Actualiza la app.');
    Event::assertNotDispatched(TicketRespondido::class);
    expect($ticket->refresh()->estado->value)->toBe('respondido');
});

it('con solo celular no envía correo y ofrece llamar o WhatsApp', function () {
    webEnviar(['correo' => '', 'celular' => '70012345']);
    $ticket = Ticket::query()->sole();
    webPanel($this, $this->admin);

    $this->get("/panel/soporte/{$ticket->id}")->assertOk()->assertSee('https://wa.me/59170012345', false)->assertSee('tel:+59170012345', false);
    $this->post("/panel/soporte/{$ticket->id}/mensajes", ['texto' => 'Lo llamamos.'])->assertSessionHasNoErrors();
    Queue::assertNotPushed(EnviarRespuestaDeTicketWeb::class);
    Notification::assertNothingSent();
    expect($ticket->refresh()->estado->value)->toBe('abierto');
    $this->artisan('soporte:cerrar-sin-respuesta');
    expect($ticket->refresh()->estado->value)->toBe('abierto');
});

it('muestra el formulario en /soporte con el enlace de privacidad', function () {
    test()->get('/soporte')->assertOk()->assertSee('Enviar mensaje')->assertSee(route('legal.privacidad'), false);
});

it('pone el tope global por hora y por día, lo registra sin datos personales y conserva lo escrito', function (string $clave) {
    config()->set($clave, 2);
    $log = Log::spy();
    foreach (range(1, 2) as $i) {
        test()->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"]);
        webEnviar(['correo' => "t{$i}@example.com"])->assertSessionHasNoErrors();
    }
    test()->withServerVariables(['REMOTE_ADDR' => '10.1.0.9']);
    webEnviar(['correo' => 't9@example.com'])->assertSessionHasErrors('envio')->assertSessionHasInput('mensaje');

    expect(Ticket::query()->count())->toBe(2);
    $log->shouldHaveReceived('warning')->once()->withArgs(fn (string $m, array $c) => ! str_contains($m.json_encode($c), 'example'));
})->with(['soporte.web_por_hora', 'soporte.web_por_dia']);

it('un sello vale para un solo ticket: repetir devuelve la misma confirmación', function () {
    $sello = webSello();
    webEnviar(['inicio' => $sello]);
    $primera = session('ticket_web');
    webEnviar(['inicio' => $sello])->assertSessionHas('ticket_web.numero', $primera['numero'])->assertSessionHasNoErrors();
    webEnviar(['inicio' => $sello, 'mensaje' => 'Otro mensaje distinto.'])->assertSessionHasErrors('envio')->assertSessionHasInput('mensaje');
    webEnviar(['inicio' => webSello(90000)])->assertSessionHasErrors('envio');
    expect(Ticket::query()->count())->toBe(1);
});

it('cuenta CRLF como un salto y deja el nombre en una línea', function () {
    webEnviar(['nombre' => "Juan\r\nPérez", 'mensaje' => str_repeat("a\r\n", 1000)])->assertSessionHasNoErrors();
    expect(Ticket::query()->sole()->contacto_nombre)->toBe('Juan Pérez');
});

it('el correo al administrador dice que escribieron desde la web, sin contacto ni mensaje', function () {
    DB::table('sec_usuarios')->where('id', $this->admin->id)->update(['email' => 'oficina@example.com']);
    webEnviar(['nombre' => 'Juan [aquí](http://x.test)', 'correo' => 'juan@example.com']);
    $grupo = DB::table('ntf_correos_administrador')->value('grupo');
    app(EnviarCorreosPendientesAlAdministrador::class)->ejecutar($grupo);

    Notification::assertSentOnDemand(AvisoAlAdministrador::class, fn (AvisoAlAdministrador $n) => $n->quien === 'Juan aquí http x. test escribió desde la página web.' && $n->app === null);
});

it('borra los datos justo a los 12 meses de cerrado, no antes, y es idempotente', function () {
    Carbon::setTestNow('2028-03-10 12:00:00');
    $vencido = webCerrado(now()->subMonthsNoOverflow(12));
    $porSegundo = webCerrado(now()->subMonthsNoOverflow(12)->addSecond());

    $this->artisan('soporte:borrar-datos-web')->expectsOutputToContain('Tickets borrados: 1');
    $this->artisan('soporte:borrar-datos-web')->expectsOutputToContain('Tickets borrados: 0');

    $vencido->refresh();
    expect($vencido->contacto_nombre)->toBeNull()
        ->and($vencido->contacto_correo)->toBeNull()
        ->and($vencido->detalle)->toBe('Datos borrados')
        ->and($vencido->estado->value)->toBe('cerrado')
        ->and($porSegundo->refresh()->contacto_correo)->toBe('juan@example.com');
    $rastro = DB::table('plt_bitacoras')->where('tabla', 'sop_tickets')->where('registro_id', $vencido->id)->get()->toJson();
    expect($rastro)->not->toContain('juan@example.com')->not->toContain('La app no abre');

    webPanel($this, $this->admin);
    $this->get("/panel/soporte/{$vencido->id}")->assertOk()->assertSee('Datos borrados')->assertDontSee('juan@example.com');
    $this->get('/panel/soporte?tipo_cuenta=web')->assertOk()->assertSee('Datos borrados');
});

it('no borra tickets con cuenta ni abiertos, y reabrir reinicia el plazo', function () {
    Carbon::setTestNow('2028-03-10 12:00:00');
    $hace = now()->subYears(2);
    $conCuenta = webCerrado($hace);
    DB::table('sop_tickets')->where('id', $conCuenta->id)->update(['usuario_id' => $this->rosa->id, 'app' => 'cliente', 'tipo_cuenta' => 'cliente']);
    $reabierto = webCerrado($hace);
    app(ReabrirTicket::class)->comoSoporte($this->admin->id, $reabierto->id);

    $this->artisan('soporte:borrar-datos-web')->expectsOutputToContain('Tickets borrados: 0');
    app(CerrarTicket::class)->comoSoporte($this->admin->id, $reabierto->id);
    $this->artisan('soporte:borrar-datos-web')->expectsOutputToContain('Tickets borrados: 0');
});

it('al revertir la migración no quedan tickets web', function () {
    webEnviar();
    $migracion = require database_path('migrations/2027_02_22_100000_permite_tickets_de_soporte_desde_la_web.php');
    $migracion->down();

    expect(DB::table('sop_tickets')->count())->toBe(0)
        ->and(DB::table('sop_ticket_cambios_estado')->count())->toBe(0);
    $migracion->up();
});

it('neutraliza listas y enlaces en el nombre del correo al administrador', function (string $nombre, string $esperado) {
    DB::table('sec_usuarios')->where('id', $this->admin->id)->update(['email' => 'oficina@example.com']);
    webEnviar(['nombre' => $nombre]);
    app(EnviarCorreosPendientesAlAdministrador::class)->ejecutar(DB::table('ntf_correos_administrador')->value('grupo'));

    Notification::assertSentOnDemand(AvisoAlAdministrador::class, fn (AvisoAlAdministrador $n) => $n->quien === $esperado.' escribió desde la página web.');
})->with([
    ['- lista', 'lista'],
    ['1. primero', 'primero'],
    ['www.ejemplo.test', 'www. ejemplo. test'],
    ['Ana P. Roca-Sol', 'Ana P. Roca-Sol'],
]);

it('un fallo del servidor de correo no deja la dirección en la excepción', function () {
    webEnviar(['correo' => 'juan@example.com']);
    $ticket = Ticket::query()->sole();
    webPanel($this, $this->admin);
    $this->post("/panel/soporte/{$ticket->id}/mensajes", ['texto' => 'Respuesta.']);
    Notification::shouldReceive('sendNow')->andThrow(new RuntimeException('550 rechazado <juan@example.com>', 550));

    try {
        Queue::pushed(EnviarRespuestaDeTicketWeb::class)->sole()->handle();
        $this->fail('Debía fallar.');
    } catch (RuntimeException $e) {
        expect($e->getCode())->toBe(550)
            ->and($e->getPrevious())->toBeNull()
            ->and((string) $e)->not->toContain('juan@example.com');
    }
});

it('no guarda el contacto en la confirmación ni en la caché', function () {
    $sello = webSello();
    webEnviar(['inicio' => $sello]);

    expect(json_encode(session('ticket_web')))->not->toContain('juan@example.com')
        ->and(json_encode(Cache::get('soporte-web|sello|'.sha1(Crypt::decryptString($sello)))))->toContain('numero')->not->toContain('juan@example.com');
});

it('el mismo sello escrito de otra forma no crea otro ticket', function () {
    $sello = webSello();
    $reescrito = base64_encode(json_encode(json_decode(base64_decode($sello), true), JSON_PRETTY_PRINT));
    webEnviar(['inicio' => $sello]);
    webEnviar(['inicio' => $reescrito])->assertSessionHasNoErrors();

    expect($reescrito)->not->toBe($sello)->and(Ticket::query()->count())->toBe(1);
});

it('al llegar al tope global enlaza los datos de contacto de la misma página', function () {
    config()->set('soporte.web_por_hora', 1);
    webEnviar();
    test()->withServerVariables(['REMOTE_ADDR' => '10.2.0.1']);
    webEnviar(['correo' => 'b@example.com'])->assertRedirect();

    test()->get('/soporte')->assertSee('href="#soporte-contacto"', false)->assertSee('id="soporte-contacto"', false);
});
