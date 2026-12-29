<?php

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\DetectorDeUbicacion;
use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Solicitudes\Contratos\DatosServicio;
use App\Dominios\Solicitudes\Contratos\LecturaServicios;
use App\Dominios\Soporte\Aplicacion\CerrarTicketsSinRespuesta;
use App\Dominios\Soporte\Aplicacion\EliminacionDeSoporte;
use App\Dominios\Soporte\Contratos\Eventos\TicketReabierto;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\TransicionesTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\AdjuntoDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use Database\Seeders\Catalogo\SecMenuSeeder;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\Soporte\FotoConUbicacion;
use Tests\Soporte\ProveedoresFalsos;

/*
 * Tickets de soporte (ADR 0057), de punta a punta: la API que usan las apps (con token de dispositivo real), el panel
 * donde soporte los atiende (con permisos reales del rol activo), los avisos de la campana, el cierre automático y la
 * eliminación de cuenta. Contra el esquema real en SQLite en memoria; los servicios y los proveedores entran por sus
 * contratos con datos de la prueba.
 *
 * Mundo: dos clientes (`rosa`, `beto`), un proveedor (`luis`, titular del proveedor 7) y un administrador del panel.
 * El servicio 31 es de `rosa` y lo presta el proveedor 7.
 */

const SOP_UUID = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();
    Queue::fake();
    Storage::fake((string) config('medios.disco', 'local'));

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
    ]);

    foreach (['sop_ticket_cambios_estado', 'sop_adjuntos', 'sop_mensajes', 'sop_tickets', 'ntf_notificaciones', 'sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_menus', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();
    (new SecMenuSeeder)->run();

    // Un rol del panel que ve tickets pero no los atiende, y otro que no los ve.
    $lector = SecRole::query()->create(['name' => 'lector', 'description' => 'Rol de prueba', 'ambito' => 'panel', 'state' => true]);
    SecRole::query()->create(['name' => 'ciego', 'description' => 'Rol de prueba', 'ambito' => 'panel', 'state' => true]);
    DB::table('sec_rol_permisos')->insert(['rol_id' => $lector->id, 'permiso_id' => DB::table('sec_permisos')->where('code', 'soporte.ticket.ver')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

    $this->rosa = sopCuenta('rosa', 'cliente', 'cliente');
    $this->beto = sopCuenta('beto', 'cliente', 'cliente');
    $this->luis = sopCuenta('luis', 'proveedor', 'proveedor');
    $this->admin = sopCuenta('ana.panel', 'panel', 'administrador');

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([7 => new DatosProveedor(7, $this->luis->id, 'tercero', 'Proveedor Siete', 'aprobado')]));
    app()->instance(LecturaServicios::class, new class($this->rosa->id) implements LecturaServicios
    {
        public function __construct(private readonly int $clienteUsuarioId) {}

        public function datos(int $solicitudId): ?DatosServicio
        {
            return $solicitudId === 31
                ? new DatosServicio(31, 'adjudicada', 1, $this->clienteUsuarioId, 'Rosa', 7, null, '100.0000', '12000.00', null, '120.0000', null, null)
                : null;
        }
    });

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

function sopCuenta(string $username, string $tipoCuenta, string $rol): SecUser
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

/** Token de dispositivo real de la cuenta. */
function sopToken(SecUser $cuenta): string
{
    return (string) app(EmitirTokenDispositivo::class)->ejecutar($cuenta, SOP_UUID)->tokenPlano;
}

/** @param  array<string, mixed>  $extra */
function sopAbrir(SecUser $cuenta, array $extra = []): int
{
    $respuesta = comoDispositivo(sopToken($cuenta))->postJson('/api/soporte/tickets', [
        'categoria' => 'problema_tecnico',
        'asunto' => 'No me carga el mapa',
        'detalle' => 'Desde ayer el mapa se queda en blanco al abrir la pantalla.',
        ...$extra,
    ])->assertCreated();

    return (int) $respuesta->json('ticket.id');
}

/** Entra al panel como `$cuenta`, operando con su rol. */
function sopEntrarAlPanel(object $prueba, SecUser $cuenta, string $rol = 'administrador'): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', $rol)->value('id')]);
}

function sopImagen(string $nombre = 'captura.jpg'): UploadedFile
{
    return UploadedFile::fake()->image($nombre, 200, 200)->size(40);
}

// --- Sin sesión ----------------------------------------------------------------------------

dataset('rutas de soporte', [
    ['POST', '/api/soporte/tickets'],
    ['GET', '/api/soporte/tickets'],
    ['GET', '/api/soporte/tickets/1'],
    ['POST', '/api/soporte/tickets/1/mensajes'],
    ['POST', '/api/soporte/tickets/1/cerrar'],
    ['POST', '/api/soporte/tickets/1/reabrir'],
    ['GET', '/api/soporte/adjuntos/1/archivo'],
]);

it('rechaza sin token las rutas de soporte de la API', function (string $metodo, string $ruta) {
    test()->json($metodo, $ruta, [])->assertUnauthorized();
})->with('rutas de soporte');

dataset('rutas de soporte del panel', [
    ['GET', '/panel/soporte'],
    ['GET', '/panel/soporte/1'],
    ['POST', '/panel/soporte/1/tomar'],
    ['POST', '/panel/soporte/1/mensajes'],
    ['POST', '/panel/soporte/1/cerrar'],
    ['POST', '/panel/soporte/1/reabrir'],
    ['GET', '/panel/soporte/adjuntos/1/archivo'],
]);

it('no entrega el panel de soporte sin sesión del panel', function (string $metodo, string $ruta) {
    expect(test()->call($metodo, $ruta)->getStatusCode())->toBeIn([302, 401, 403, 419]);
})->with('rutas de soporte del panel');

// --- Abrir un ticket -----------------------------------------------------------------------

it('el cliente abre un ticket y soporte recibe el aviso', function () {
    $respuesta = comoDispositivo(sopToken($this->rosa))->postJson('/api/soporte/tickets', [
        'categoria' => 'sugerencia', 'asunto' => 'Un filtro más', 'detalle' => 'Me gustaría filtrar mis solicitudes por cultivo.',
        'app' => 'cliente', 'version_app' => '1.4.2',
    ])->assertCreated();

    $respuesta->assertJsonPath('ticket.estado', 'abierto')
        ->assertJsonPath('ticket.categoria', 'sugerencia')
        ->assertJsonPath('ticket.app', 'cliente')
        ->assertJsonPath('ticket.version_app', '1.4.2')
        ->assertJsonPath('ticket.solicitud_id', null)
        ->assertJsonPath('ticket.capturas', [])
        ->assertJsonPath('ticket.mensajes', []);

    $ticket = Ticket::query()->findOrFail($respuesta->json('ticket.id'));
    expect($ticket->usuario_id)->toBe($this->rosa->id)
        ->and($ticket->tipo_cuenta->value)->toBe('cliente')
        ->and(DB::table('sop_ticket_cambios_estado')->where('ticket_id', $ticket->id)->count())->toBe(1)
        ->and(DB::table('ntf_notificaciones')->where('usuario_id', $this->admin->id)->where('tipo', 'ticket_creado')->where('recurso_tipo', 'ticket')->where('recurso_id', $ticket->id)->count())->toBe(1);
});

it('el proveedor abre un ticket desde la app del operador', function () {
    $id = sopAbrir($this->luis, ['app' => 'operador']);

    expect(Ticket::query()->findOrFail($id)->app)->toBe('operador');
});

it('rechaza datos inválidos con 422 y el campo', function (array $cuerpo, string $campo) {
    comoDispositivo(sopToken($this->rosa))->postJson('/api/soporte/tickets', [
        'categoria' => 'consulta', 'asunto' => 'Una duda', 'detalle' => 'Quiero saber cómo funciona esto.', ...$cuerpo,
    ])->assertUnprocessable()->assertJsonValidationErrors($campo);
})->with([
    'categoría fuera del catálogo' => [['categoria' => 'chisme'], 'categoria'],
    'reclamo ya no es categoría de ticket' => [['categoria' => 'reclamo'], 'categoria'],
    'detalle demasiado corto' => [['detalle' => 'corto'], 'detalle'],
    'sin asunto' => [['asunto' => ''], 'asunto'],
    'app que no es de la cuenta' => [['app' => 'operador'], 'app'],
    'app desconocida' => [['app' => 'otra'], 'app'],
]);

it('limita los tickets sin cerrar por cuenta con 429 y se libera al cerrar uno', function () {
    config(['soporte.abiertos_max' => 2]);
    $primero = sopAbrir($this->rosa);
    sopAbrir($this->rosa);

    comoDispositivo(sopToken($this->rosa))->postJson('/api/soporte/tickets', ['categoria' => 'queja', 'asunto' => 'Otra más', 'detalle' => 'Ya van tres consultas seguidas.'])
        ->assertStatus(429);

    comoDispositivo(sopToken($this->rosa))->postJson("/api/soporte/tickets/{$primero}/cerrar")->assertOk();
    sopAbrir($this->rosa);
});

it('un servicio propio se puede mencionar y uno ajeno o inexistente responde 404', function () {
    expect(sopAbrir($this->rosa, ['solicitud_id' => 31]))->toBeInt()
        ->and(sopAbrir($this->luis, ['solicitud_id' => 31]))->toBeInt();

    comoDispositivo(sopToken($this->beto))->postJson('/api/soporte/tickets', ['categoria' => 'queja', 'asunto' => 'Del servicio', 'detalle' => 'Este servicio no es mío, pero lo digo.', 'solicitud_id' => 31])->assertNotFound();
    comoDispositivo(sopToken($this->rosa))->postJson('/api/soporte/tickets', ['categoria' => 'queja', 'asunto' => 'Del servicio', 'detalle' => 'Este servicio no existe del todo.', 'solicitud_id' => 99])->assertNotFound();
});

it('una cuenta del panel no usa la API de soporte de las apps', function () {
    $token = sopToken($this->rosa);
    SecUser::query()->whereKey($this->rosa->id)->update(['tipo_cuenta' => 'panel']);

    comoDispositivo($token)->getJson('/api/soporte/tickets')->assertStatus(401);
});

// --- Capturas ------------------------------------------------------------------------------

it('guarda las capturas en el disco privado, las sirve a su dueño y a nadie más', function () {
    $respuesta = comoDispositivo(sopToken($this->rosa))->post('/api/soporte/tickets', [
        'categoria' => 'problema_tecnico', 'asunto' => 'Se cierra sola', 'detalle' => 'Al abrir la cámara la app se cierra.',
        'capturas' => [sopImagen('a.jpg'), sopImagen('b.png')],
    ], ['Accept' => 'application/json'])->assertCreated();

    expect($respuesta->json('ticket.capturas'))->toHaveCount(2);
    $captura = $respuesta->json('ticket.capturas.0');
    $adjunto = AdjuntoDeTicket::query()->findOrFail($captura['id']);

    expect($adjunto->archivo)->toStartWith('soporte/'.$respuesta->json('ticket.id').'/')
        ->and($adjunto->mensaje_id)->toBeNull()
        ->and($captura['url'])->toBe("/api/soporte/adjuntos/{$adjunto->id}/archivo")
        ->and(Storage::disk((string) config('medios.disco', 'local'))->exists($adjunto->archivo))->toBeTrue();

    comoDispositivo(sopToken($this->rosa))->get($captura['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    comoDispositivo(sopToken($this->beto))->getJson($captura['url'])->assertNotFound();
});

it('guarda las capturas sin ubicación y rechaza la que no puede leer, sin dejar archivos', function () {
    $id = sopAbrir($this->rosa);
    $token = sopToken($this->rosa);
    $enviar = fn (array $capturas) => comoDispositivo($token)->post("/api/soporte/tickets/{$id}/mensajes", ['texto' => 'Van capturas', 'capturas' => $capturas], ['Accept' => 'application/json']);
    $disco = Storage::disk((string) config('medios.disco', 'local'));

    $enviar([FotoConUbicacion::subida()])->assertCreated();
    $adjunto = AdjuntoDeTicket::query()->where('ticket_id', $id)->sole();
    $guardada = (string) $disco->get($adjunto->archivo);

    expect(DetectorDeUbicacion::lleva($guardada))->toBeFalse()
        ->and($adjunto->peso)->toBe(strlen($guardada))
        ->and($adjunto->mime)->toBe('image/jpeg');

    $enviar([sopImagen(), UploadedFile::fake()->createWithContent('rota.jpg', 'no es una foto')])->assertUnprocessable()->assertJsonValidationErrors('adjuntos');
    expect(AdjuntoDeTicket::query()->where('ticket_id', $id)->count())->toBe(1)
        ->and(array_filter($disco->allFiles("soporte/{$id}"), fn (string $ruta): bool => ! AlmacenDeMedios::esRutaDeDerivado($ruta)))->toHaveCount(1);
});

it('rechaza más capturas que el máximo del ticket y las que no son imágenes', function () {
    config(['medios.limites.por_entidad.soporte_ticket' => 2]);
    $id = sopAbrir($this->rosa);
    $token = sopToken($this->rosa);

    comoDispositivo($token)->post("/api/soporte/tickets/{$id}/mensajes", ['texto' => 'Aquí van dos', 'capturas' => [sopImagen('a.jpg'), sopImagen('b.jpg')]], ['Accept' => 'application/json'])->assertCreated();
    comoDispositivo($token)->post("/api/soporte/tickets/{$id}/mensajes", ['texto' => 'Una más', 'capturas' => [sopImagen('c.jpg')]], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('adjuntos');
    comoDispositivo($token)->post("/api/soporte/tickets/{$id}/mensajes", ['texto' => 'Un PDF', 'capturas' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')]], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('capturas.0');

    expect(AdjuntoDeTicket::query()->where('ticket_id', $id)->count())->toBe(2);
});

// --- Mis tickets y el alcance --------------------------------------------------------------

it('cada cuenta ve solo sus tickets, con filtro de estado y paginación', function () {
    $propio = sopAbrir($this->rosa);
    $otroPropio = sopAbrir($this->rosa);
    $ajeno = sopAbrir($this->beto);
    comoDispositivo(sopToken($this->rosa))->postJson("/api/soporte/tickets/{$otroPropio}/cerrar")->assertOk();

    $lista = comoDispositivo(sopToken($this->rosa))->getJson('/api/soporte/tickets')->assertOk();
    expect(collect($lista->json('tickets'))->pluck('id')->all())->toBe([$otroPropio, $propio])
        ->and($lista->json('pagina'))->toBe(1)->and($lista->json('paginas'))->toBe(1)->and($lista->json('total'))->toBe(2)
        ->and($lista->json('tickets.0'))->not->toHaveKey('mensajes');

    $cerrados = comoDispositivo(sopToken($this->rosa))->getJson('/api/soporte/tickets?estado=cerrado')->assertOk();
    expect(collect($cerrados->json('tickets'))->pluck('id')->all())->toBe([$otroPropio]);

    comoDispositivo(sopToken($this->beto))->getJson("/api/soporte/tickets/{$propio}")->assertNotFound();
    comoDispositivo(sopToken($this->beto))->postJson("/api/soporte/tickets/{$propio}/mensajes", ['texto' => 'Me meto en lo ajeno'])->assertNotFound();
    comoDispositivo(sopToken($this->beto))->postJson("/api/soporte/tickets/{$propio}/cerrar")->assertNotFound();
    comoDispositivo(sopToken($this->beto))->postJson("/api/soporte/tickets/{$propio}/reabrir")->assertNotFound();
    expect($ajeno)->toBeInt()
        ->and(Ticket::query()->findOrFail($propio)->estado)->toBe(EstadoTicket::Abierto);
});

// --- El hilo -------------------------------------------------------------------------------

it('soporte responde desde el panel, la persona recibe el aviso y contesta en el hilo', function () {
    $id = sopAbrir($this->rosa);

    sopEntrarAlPanel($this, $this->admin);
    $this->post("/panel/soporte/{$id}/mensajes", ['texto' => 'Hola Rosa, ya lo estamos revisando.'])->assertRedirect(route('panel.soporte.show', $id));

    $ticket = Ticket::query()->findOrFail($id);
    expect($ticket->estado)->toBe(EstadoTicket::Respondido)
        ->and($ticket->atendido_por)->toBe($this->admin->id);

    // El aviso llega a la campana de la app, apuntando al ticket.
    $avisos = comoDispositivo(sopToken($this->rosa))->getJson('/api/notificaciones')->assertOk()->json('data');
    $aviso = collect($avisos)->firstWhere('tipo', 'ticket_respondido');
    expect($aviso)->not->toBeNull()
        ->and($aviso['recurso_tipo'])->toBe('ticket')
        ->and($aviso['recurso_id'])->toBe($id)
        ->and($aviso['titulo'])->toContain("#{$id}");

    $detalle = comoDispositivo(sopToken($this->rosa))->getJson("/api/soporte/tickets/{$id}")->assertOk();
    expect($detalle->json('ticket.estado'))->toBe('respondido')
        ->and($detalle->json('ticket.mensajes.0.autor'))->toBe('soporte');

    $respuesta = comoDispositivo(sopToken($this->rosa))->postJson("/api/soporte/tickets/{$id}/mensajes", ['texto' => 'Gracias, sigo igual.'])->assertCreated();
    expect($respuesta->json('ticket.estado'))->toBe('en_atencion')
        ->and($respuesta->json('ticket.mensajes'))->toHaveCount(2)
        ->and($respuesta->json('ticket.mensajes.1.autor'))->toBe('cliente')
        ->and(DB::table('ntf_notificaciones')->where('usuario_id', $this->admin->id)->where('tipo', 'ticket_con_respuesta')->count())->toBe(1);
});

it('un mensaje de la persona sobre un ticket que soporte aún no atiende no cambia su estado', function () {
    $id = sopAbrir($this->rosa);

    $respuesta = comoDispositivo(sopToken($this->rosa))->postJson("/api/soporte/tickets/{$id}/mensajes", ['texto' => 'Agrego un dato más.'])->assertCreated();

    expect($respuesta->json('ticket.estado'))->toBe('abierto');
});

it('cerrar es idempotente, un ticket cerrado no admite mensajes y se reabre dentro del plazo', function () {
    $id = sopAbrir($this->rosa);
    $token = sopToken($this->rosa);

    comoDispositivo($token)->postJson("/api/soporte/tickets/{$id}/reabrir")->assertStatus(409);

    $cerrado = comoDispositivo($token)->postJson("/api/soporte/tickets/{$id}/cerrar")->assertOk();
    expect($cerrado->json('ticket.estado'))->toBe('cerrado')
        ->and($cerrado->json('ticket.cerrado_por'))->toBe('cliente')
        ->and($cerrado->json('ticket.reabrible_hasta'))->not->toBeNull();
    comoDispositivo($token)->postJson("/api/soporte/tickets/{$id}/cerrar")->assertOk()->assertJsonPath('ticket.estado', 'cerrado');
    expect(DB::table('sop_ticket_cambios_estado')->where('ticket_id', $id)->where('estado_nuevo', 'cerrado')->count())->toBe(1);

    comoDispositivo($token)->postJson("/api/soporte/tickets/{$id}/mensajes", ['texto' => '¿Sigue ahí alguien?'])->assertStatus(409);

    $reabierto = comoDispositivo($token)->postJson("/api/soporte/tickets/{$id}/reabrir")->assertOk();
    expect($reabierto->json('ticket.estado'))->toBe('abierto')
        ->and($reabierto->json('ticket.cerrado_en'))->toBeNull()
        ->and($reabierto->json('ticket.reabrible_hasta'))->toBeNull();
});

it('la persona no reabre pasado el plazo, pero soporte sí', function () {
    $id = sopAbrir($this->rosa);
    comoDispositivo(sopToken($this->rosa))->postJson("/api/soporte/tickets/{$id}/cerrar")->assertOk();

    Carbon::setTestNow(now()->addDays(15));

    try {
        comoDispositivo(sopToken($this->rosa))->postJson("/api/soporte/tickets/{$id}/reabrir")->assertUnprocessable()->assertJsonValidationErrors('ticket');

        sopEntrarAlPanel($this, $this->admin);
        $this->post("/panel/soporte/{$id}/reabrir")->assertRedirect();
        expect(Ticket::query()->findOrFail($id)->estado)->toBe(EstadoTicket::Abierto);
    } finally {
        Carbon::setTestNow();
    }
});

it('el cierre automático cierra los respondidos sin respuesta y deja los demás', function () {
    $viejo = sopAbrir($this->rosa);
    $reciente = sopAbrir($this->rosa);
    $abierto = sopAbrir($this->beto);

    sopEntrarAlPanel($this, $this->admin);
    $this->post("/panel/soporte/{$viejo}/mensajes", ['texto' => 'Revisa y cuéntanos.']);
    $this->post("/panel/soporte/{$reciente}/mensajes", ['texto' => 'Revisa y cuéntanos.']);
    Ticket::query()->whereKey($viejo)->update(['ultima_actividad_en' => now()->subDays(8)]);

    expect(app(CerrarTicketsSinRespuesta::class)->ejecutar())->toBe(1)
        ->and(app(CerrarTicketsSinRespuesta::class)->ejecutar())->toBe(0);

    expect(Ticket::query()->findOrFail($viejo)->estado)->toBe(EstadoTicket::Cerrado)
        ->and(Ticket::query()->findOrFail($viejo)->cerrado_por_rol)->toBe('sistema')
        ->and(Ticket::query()->findOrFail($reciente)->estado)->toBe(EstadoTicket::Respondido)
        ->and(Ticket::query()->findOrFail($abierto)->estado)->toBe(EstadoTicket::Abierto);
});

// --- El panel ------------------------------------------------------------------------------

it('la bandeja del panel pide soporte.ticket.ver y lista primero lo que espera a soporte', function () {
    $viejo = sopAbrir($this->rosa, ['asunto' => 'Primero en llegar']);
    $cerrado = sopAbrir($this->beto, ['asunto' => 'Ya resuelto']);
    comoDispositivo(sopToken($this->beto))->postJson("/api/soporte/tickets/{$cerrado}/cerrar")->assertOk();

    sopCuenta('sin.permiso', 'panel', 'ciego');
    sopEntrarAlPanel($this, SecUser::query()->where('username', 'sin.permiso')->firstOrFail(), 'ciego');
    $this->get('/panel/soporte')->assertForbidden();
    $this->get("/panel/soporte/{$viejo}")->assertForbidden();

    sopEntrarAlPanel($this, $this->admin);
    $html = $this->get('/panel/soporte')->assertOk()->assertSee('Tickets de soporte')->getContent();
    expect(strpos($html, 'Primero en llegar'))->toBeLessThan(strpos($html, 'Ya resuelto'));

    $this->get('/panel/soporte?estado=cerrado')->assertOk()->assertSee('Ya resuelto')->assertDontSee('Primero en llegar');
    $this->get('/panel/soporte?categoria=consulta')->assertOk()->assertSee('Sin resultados para este filtro');
});

it('la ficha muestra el ticket, su autor y sus capturas; atender, responder y cerrar piden soporte.ticket.atender', function () {
    $respuesta = comoDispositivo(sopToken($this->rosa))->post('/api/soporte/tickets', [
        'categoria' => 'queja', 'asunto' => 'Demora en la aprobación', 'detalle' => 'Subí mis documentos hace una semana.',
        'capturas' => [sopImagen()], 'solicitud_id' => 31,
    ], ['Accept' => 'application/json'])->assertCreated();
    $id = (int) $respuesta->json('ticket.id');
    $adjuntoId = (int) $respuesta->json('ticket.capturas.0.id');

    sopCuenta('solo.lectura', 'panel', 'lector');
    sopEntrarAlPanel($this, SecUser::query()->where('username', 'solo.lectura')->firstOrFail(), 'lector');
    $this->get("/panel/soporte/{$id}")->assertOk()->assertSee('Demora en la aprobación')->assertSee('Rosa')->assertDontSee('Atender el ticket');
    $this->get("/panel/soporte/adjuntos/{$adjuntoId}/archivo")->assertOk();
    $this->post("/panel/soporte/{$id}/tomar")->assertForbidden();
    $this->post("/panel/soporte/{$id}/mensajes", ['texto' => 'Intento responder'])->assertForbidden();
    $this->post("/panel/soporte/{$id}/cerrar")->assertForbidden();

    sopEntrarAlPanel($this, $this->admin);
    $this->get("/panel/soporte/{$id}")->assertOk()->assertSee('Atender el ticket')->assertSee('#31');

    $this->post("/panel/soporte/{$id}/tomar")->assertRedirect();
    expect(Ticket::query()->findOrFail($id)->estado)->toBe(EstadoTicket::EnAtencion);
    $this->post("/panel/soporte/{$id}/tomar")->assertRedirect();

    $this->post("/panel/soporte/{$id}/mensajes", ['texto' => ''])->assertSessionHasErrors('texto');
    $this->post("/panel/soporte/{$id}/mensajes", ['texto' => 'Ya está aprobada.'])->assertRedirect();
    $this->get("/panel/soporte/{$id}")->assertOk()->assertSee('Ya está aprobada.');

    $this->post("/panel/soporte/{$id}/cerrar")->assertRedirect();
    expect(Ticket::query()->findOrFail($id)->estado)->toBe(EstadoTicket::Cerrado);
    $this->post("/panel/soporte/{$id}/mensajes", ['texto' => 'Una más'])->assertSessionHasErrors('estado');
    $this->post("/panel/soporte/{$id}/reabrir")->assertRedirect();
    expect(Ticket::query()->findOrFail($id)->estado)->toBe(EstadoTicket::Abierto);
});

it('un ticket que no existe da 404 en el panel', function () {
    sopEntrarAlPanel($this, $this->admin);

    $this->get('/panel/soporte/999')->assertNotFound();
    $this->get('/panel/soporte/adjuntos/999/archivo')->assertNotFound();
});

// --- Reglas puras y eliminación de cuenta --------------------------------------------------

it('la tabla de transiciones del ticket permite solo los pasos del ADR', function () {
    expect(TransicionesTicket::permitida(EstadoTicket::Abierto, EstadoTicket::Respondido))->toBeTrue()
        ->and(TransicionesTicket::permitida(EstadoTicket::Respondido, EstadoTicket::EnAtencion))->toBeTrue()
        ->and(TransicionesTicket::permitida(EstadoTicket::Cerrado, EstadoTicket::Abierto))->toBeTrue()
        ->and(TransicionesTicket::permitida(EstadoTicket::Cerrado, EstadoTicket::Respondido))->toBeFalse()
        ->and(TransicionesTicket::permitida(EstadoTicket::Respondido, EstadoTicket::Abierto))->toBeFalse()
        ->and(TransicionesTicket::destinosDesde(EstadoTicket::Cerrado))->toBe([EstadoTicket::Abierto]);
});

it('eliminar la cuenta borra las capturas y el texto de la persona y deja las respuestas de soporte', function () {
    $id = (int) comoDispositivo(sopToken($this->rosa))->post('/api/soporte/tickets', [
        'categoria' => 'consulta', 'asunto' => 'Mi teléfono es 70012345', 'detalle' => 'Llámenme al 70012345 por favor.',
        'capturas' => [sopImagen()],
    ], ['Accept' => 'application/json'])->assertCreated()->json('ticket.id');
    comoDispositivo(sopToken($this->rosa))->postJson("/api/soporte/tickets/{$id}/mensajes", ['texto' => 'Mi correo es rosa@ejemplo.bo'])->assertCreated();
    sopEntrarAlPanel($this, $this->admin);
    $this->post("/panel/soporte/{$id}/mensajes", ['texto' => 'Te escribimos hoy.']);

    $ruta = (string) AdjuntoDeTicket::query()->where('ticket_id', $id)->value('archivo');
    expect(Storage::disk((string) config('medios.disco', 'local'))->exists($ruta))->toBeTrue()
        ->and(app(EliminacionDeSoporte::class)->impedimentos($this->rosa->id))->toBe([]);

    app(EliminacionDeSoporte::class)->anonimizar($this->rosa->id);
    app(EliminacionDeSoporte::class)->anonimizar($this->rosa->id);

    $ticket = Ticket::query()->findOrFail($id);
    expect(Storage::disk((string) config('medios.disco', 'local'))->exists($ruta))->toBeFalse()
        ->and($ticket->asunto)->not->toContain('70012345')
        ->and($ticket->detalle)->not->toContain('70012345')
        ->and(DB::table('sop_mensajes')->where('ticket_id', $id)->where('autor_rol', 'cliente')->value('texto'))->not->toContain('rosa@ejemplo.bo')
        ->and(DB::table('sop_mensajes')->where('ticket_id', $id)->where('autor_rol', 'soporte')->value('texto'))->toBe('Te escribimos hoy.')
        ->and(AdjuntoDeTicket::query()->where('ticket_id', $id)->count())->toBe(0);
});

it('cada reapertura de la persona se anuncia con su propia identidad', function () {
    $id = sopAbrir($this->rosa);
    $token = sopToken($this->rosa);
    Event::fake([TicketReabierto::class]);

    foreach ([1, 2] as $vez) {
        comoDispositivo($token)->postJson("/api/soporte/tickets/{$id}/cerrar")->assertOk();
        comoDispositivo($token)->postJson("/api/soporte/tickets/{$id}/reabrir")->assertOk();
    }

    $anunciados = Event::dispatched(TicketReabierto::class)->map(fn (array $argumentos): TicketReabierto => $argumentos[0]);

    expect($anunciados)->toHaveCount(2)
        ->and($anunciados->pluck('reaperturaId')->unique())->toHaveCount(2)
        ->and($anunciados->pluck('usuarioId')->unique()->all())->toBe([$this->rosa->id]);
});

it('cuando reabre el personal desde el panel no se pide soporte', function () {
    $id = sopAbrir($this->rosa);
    comoDispositivo(sopToken($this->rosa))->postJson("/api/soporte/tickets/{$id}/cerrar")->assertOk();
    Event::fake([TicketReabierto::class]);

    sopEntrarAlPanel($this, $this->admin);
    $this->post("/panel/soporte/{$id}/reabrir")->assertRedirect();

    expect(Ticket::query()->findOrFail($id)->estado)->toBe(EstadoTicket::Abierto);
    Event::assertNotDispatched(TicketReabierto::class);
});

it('una cuenta sancionada sigue pudiendo abrir un ticket de soporte', function () {
    Esquema::migrar(['create_cal_restricciones_table', 'create_cal_restriccion_resoluciones_table']);
    $restriccion = DB::table('cal_restricciones')->insertGetId(['sujeto_tipo' => 'cliente', 'cuenta_usuario_id' => $this->rosa->id, 'solicitud_id' => 1, 'nivel' => 'suspension', 'puntos' => 6, 'motivo' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('cal_restriccion_resoluciones')->insert(['restriccion_id' => $restriccion, 'decision' => 'confirmada', 'desde' => now(), 'hasta' => now()->addDays(14), 'motivo' => 'x', 'autor_usuario_id' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);

    expect(sopAbrir($this->rosa))->toBeGreaterThan(0);
});
