<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Soporte\Contratos\Eventos\TicketCreado;
use App\Dominios\Soporte\Contratos\Eventos\TicketRespondido;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use App\Dominios\Soporte\Infraestructura\Notificaciones\RespuestaDeTicketWeb;
use Database\Seeders\Catalogo\SecMenuSeeder;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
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

/** @param  array<string, mixed>  $extra */
function webEnviar(array $extra = [])
{
    return test()->post('/soporte', [
        'nombre' => 'Juan Pérez', 'correo' => 'juan@example.com', 'celular' => '', 'tipo' => 'problema_app',
        'mensaje' => 'La app no abre desde ayer.', 'inicio' => Crypt::encryptString((string) (now()->getTimestamp() - 30)),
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
    webEnviar(['inicio' => $sello === 'ahora' ? Crypt::encryptString((string) now()->getTimestamp()) : $sello])->assertSessionHasErrors('envio');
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
    Notification::assertNothingSent();
});

it('muestra el formulario en /soporte con el enlace de privacidad', function () {
    test()->get('/soporte')->assertOk()->assertSee('Enviar mensaje')->assertSee(route('legal.privacidad'), false);
});
