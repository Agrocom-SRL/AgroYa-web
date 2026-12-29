<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\MensajeDelChatCreado;
use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatRevisado;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Bloqueo;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use Database\Seeders\Catalogo\SecMenuSeeder;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;

/*
 * Reportar y bloquear en el chat (ADR 0047, puntos 15 a 18), de punta a punta: la API que usan las apps (con token de
 * dispositivo real), el panel donde soporte modera (con permisos reales del rol activo) y el efecto en el chat.
 * Contra el esquema real en SQLite en memoria; el proveedor entra por su contrato con datos de la prueba.
 *
 * Mundo: el servicio 31 es de `rosa` (cliente) y lo presta el proveedor 7, de `luis`; `beto` es un cliente ajeno.
 */

const RBC_UUID = '7a2d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();
    Queue::fake();
    Event::fake([MensajeDelChatCreado::class, AvisoDeNegociacion::class]);
    Storage::fake((string) config('medios.disco', 'local'));
    Carbon::setTestNow(Carbon::parse('2026-12-10 09:00:00'));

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
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_prv_proveedores_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_mensajes_table',
        'create_neg_preferencias_table',
        ...Esquema::PENALIZACIONES,
    ]);

    foreach (['neg_reportes', 'neg_bloqueos', 'neg_mensajes', 'neg_ofertas', 'sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes', 'plt_bitacoras', 'ntf_notificaciones', 'sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_menus', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();
    (new SecMenuSeeder)->run();

    // Un rol del panel que ve los reportes pero no los resuelve, y otro que no los ve.
    $lector = SecRole::query()->create(['name' => 'lector', 'description' => 'Rol de prueba', 'ambito' => 'panel', 'state' => true]);
    SecRole::query()->create(['name' => 'ciego', 'description' => 'Rol de prueba', 'ambito' => 'panel', 'state' => true]);
    DB::table('sec_rol_permisos')->insert(['rol_id' => $lector->id, 'permiso_id' => DB::table('sec_permisos')->where('code', 'negociacion.reporte.ver')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

    $this->rosa = rbcCuenta('rosa', 'cliente', 'cliente');
    $this->beto = rbcCuenta('beto', 'cliente', 'cliente');
    $this->luis = rbcCuenta('luis', 'proveedor', 'proveedor');
    $this->admin = rbcCuenta('ana.panel', 'panel', 'administrador');

    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => $this->rosa->id, 'nombre' => 'Rosa Agro', 'telefono' => '70011122', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('sol_terrenos')->insert([
        'id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote Norte', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('sol_solicitudes_servicio')->insert([
        'id' => 31, 'uuid_cliente' => '00000000-0000-4000-8000-000000000031', 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '100.0000', 'producto_indicado' => 'Glifosato', 'estado' => 'adjudicada', 'proveedor_id' => 7,
        'precio_ha_propuesto' => '120.0000', 'precio_ha_acordado' => '120.0000', 'monto_estimado' => '12000.00', 'created_at' => now(), 'updated_at' => now(),
    ]);

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([7 => new DatosProveedor(7, $this->luis->id, 'independiente', 'Proveedor Siete', 'aprobado')]));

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

afterEach(fn () => Carbon::setTestNow());

function rbcCuenta(string $username, string $tipoCuenta, string $rol): SecUser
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

function rbcToken(SecUser $cuenta): string
{
    return (string) app(EmitirTokenDispositivo::class)->ejecutar($cuenta, RBC_UUID)->tokenPlano;
}

function rbcMensaje(int $autorUsuarioId, string $rol, string $texto, string $tipo = 'texto'): Mensaje
{
    static $n = 0;
    $n++;

    return Mensaje::query()->create([
        'uuid_cliente' => sprintf('50000000-0000-4000-8000-%012d', $n), 'solicitud_id' => 31, 'autor_usuario_id' => $autorUsuarioId, 'autor_rol' => $rol,
        'tipo' => $tipo, 'texto' => $texto, ...($tipo === 'foto' ? ['archivo' => "servicios/31/chat/foto{$n}.jpg", 'hash' => str_repeat('a', 64), 'bytes' => 1000] : []),
    ]);
}

function rbcEntrarAlPanel(object $prueba, SecUser $cuenta, string $rol = 'administrador'): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', $rol)->value('id')]);
}

/** @return array<string, mixed> */
function rbcReporte(array $extra = []): array
{
    return ['motivo' => 'acoso_o_insultos', 'detalle' => 'Me insulta', 'consentimiento' => true, ...$extra];
}

// --- Sin sesión ----------------------------------------------------------------------------

dataset('rutas de moderación del chat', [
    ['POST', '/api/mensajes/1/reportar'],
    ['POST', '/api/solicitudes/31/chat/reportar'],
    ['POST', '/api/solicitudes/31/bloquear'],
    ['GET', '/api/bloqueos'],
    ['POST', '/api/bloqueos/1/desbloquear'],
]);

it('rechaza sin token las rutas de moderación del chat', function (string $metodo, string $ruta) {
    test()->json($metodo, $ruta, [])->assertUnauthorized();
})->with('rutas de moderación del chat');

dataset('rutas del panel de reportes', [
    ['GET', '/panel/reportes-chat'],
    ['GET', '/panel/reportes-chat/1'],
    ['GET', '/panel/reportes-chat/1/fotos/1'],
    ['POST', '/panel/reportes-chat/1/resolver'],
]);

it('manda al login a quien no tiene sesión del panel', function (string $metodo, string $ruta) {
    test()->call($metodo, $ruta)->assertRedirect();
})->with('rutas del panel de reportes');

// --- Reportar ------------------------------------------------------------------------------

it('reporta un mensaje de la otra parte y crea un reporte abierto para soporte', function () {
    $mensaje = rbcMensaje($this->luis->id, 'proveedor', 'Eres un inútil');

    $respuesta = comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte())->assertCreated();

    $respuesta->assertJsonPath('reporte.objeto', 'mensaje')
        ->assertJsonPath('reporte.mensaje_id', $mensaje->id)
        ->assertJsonPath('reporte.motivo', 'acoso_o_insultos')
        ->assertJsonPath('reporte.estado', 'abierto')
        ->assertJsonMissingPath('reporte.reportado_usuario_id');
    $fila = DB::table('neg_reportes')->first();
    expect($fila->reportante_usuario_id)->toBe($this->rosa->id)->and($fila->reportado_usuario_id)->toBe($this->luis->id)
        ->and($fila->reportante_rol)->toBe('cliente')->and((int) $fila->consentimiento_lectura)->toBe(1);
});

it('reportar de nuevo lo mismo devuelve el reporte abierto y no duplica', function () {
    $mensaje = rbcMensaje($this->luis->id, 'proveedor', 'Eres un inútil');
    $token = rbcToken($this->rosa);

    $primero = comoDispositivo($token)->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte())->assertCreated()->json('reporte.id');
    $segundo = comoDispositivo($token)->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte(['motivo' => 'amenazas']))->assertOk()->json('reporte.id');

    expect($segundo)->toBe($primero)->and(Reporte::query()->count())->toBe(1);
});

it('reporta una foto del chat y la conversación entera, cada uno una vez por cuenta', function () {
    $foto = rbcMensaje($this->luis->id, 'proveedor', 'Mira', 'foto');
    $rosa = rbcToken($this->rosa);
    $luis = rbcToken($this->luis);

    comoDispositivo($rosa)->postJson("/api/mensajes/{$foto->id}/reportar", rbcReporte(['motivo' => 'contenido_sexual_o_violento']))->assertCreated();
    comoDispositivo($rosa)->postJson('/api/solicitudes/31/chat/reportar', rbcReporte())->assertCreated()->assertJsonPath('reporte.objeto', 'conversacion')->assertJsonPath('reporte.mensaje_id', null);
    comoDispositivo($rosa)->postJson('/api/solicitudes/31/chat/reportar', rbcReporte())->assertOk();
    comoDispositivo($luis)->postJson('/api/solicitudes/31/chat/reportar', rbcReporte(['motivo' => 'otro', 'detalle' => null]))->assertCreated();

    expect(Reporte::query()->count())->toBe(3)
        ->and(Reporte::query()->where('reportante_usuario_id', $this->luis->id)->value('reportado_usuario_id'))->toBe($this->rosa->id);
});

it('no deja reportar a quien no es parte del servicio, ni lo propio, ni una línea de sistema', function () {
    $ajeno = rbcMensaje($this->luis->id, 'proveedor', 'Hola');
    $propio = rbcMensaje($this->rosa->id, 'cliente', 'Buen día');
    $sistema = Mensaje::query()->create(['uuid_cliente' => '60000000-0000-4000-8000-000000000001', 'solicitud_id' => 31, 'autor_usuario_id' => null, 'autor_rol' => 'sistema', 'tipo' => 'sistema', 'evento' => 'solicitud_adjudicada', 'texto' => 'Adjudicada']);

    comoDispositivo(rbcToken($this->beto))->postJson("/api/mensajes/{$ajeno->id}/reportar", rbcReporte())->assertNotFound();
    comoDispositivo(rbcToken($this->beto))->postJson('/api/solicitudes/31/chat/reportar', rbcReporte())->assertNotFound();
    comoDispositivo(rbcToken($this->rosa))->postJson('/api/mensajes/9999/reportar', rbcReporte())->assertNotFound();
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$propio->id}/reportar", rbcReporte())->assertUnprocessable()->assertJsonPath('codigo', 'mensaje_no_reportable');
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$sistema->id}/reportar", rbcReporte())->assertUnprocessable()->assertJsonPath('codigo', 'mensaje_no_reportable');

    expect(Reporte::query()->count())->toBe(0);
});

it('valida el motivo del catálogo, el detalle y el consentimiento', function () {
    $mensaje = rbcMensaje($this->luis->id, 'proveedor', 'Hola');
    $token = rbcToken($this->rosa);

    comoDispositivo($token)->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte(['motivo' => 'me cae mal']))->assertUnprocessable()->assertJsonValidationErrors('motivo');
    comoDispositivo($token)->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte(['detalle' => str_repeat('x', 281)]))->assertUnprocessable()->assertJsonValidationErrors('detalle');
    comoDispositivo($token)->postJson("/api/mensajes/{$mensaje->id}/reportar", ['motivo' => 'otro'])->assertUnprocessable()->assertJsonValidationErrors('consentimiento');
    comoDispositivo($token)->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte(['consentimiento' => false]))->assertUnprocessable()->assertJsonPath('codigo', 'consentimiento_requerido');

    expect(Reporte::query()->count())->toBe(0);
});

it('el chat dice qué se puede reportar y qué mensajes ya se reportaron', function () {
    $ajeno = rbcMensaje($this->luis->id, 'proveedor', 'Hola');
    $propio = rbcMensaje($this->rosa->id, 'cliente', 'Buen día');
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$ajeno->id}/reportar", rbcReporte())->assertCreated();

    $chat = comoDispositivo(rbcToken($this->rosa))->getJson('/api/solicitudes/31/mensajes')->assertOk();

    $porId = collect($chat->json('mensajes'))->keyBy('id');
    expect($porId[$ajeno->id]['puede_reportar'])->toBeTrue()->and($porId[$ajeno->id]['reportado_por_mi'])->toBeTrue()
        ->and($porId[$propio->id]['puede_reportar'])->toBeFalse()->and($porId[$propio->id]['reportado_por_mi'])->toBeFalse();
    $chat->assertJsonPath('puede_reportar', true)->assertJsonPath('puede_bloquear', true)->assertJsonPath('cerrado_por_bloqueo', false)->assertJsonPath('bloqueaste', false);
});

// --- Bloquear ------------------------------------------------------------------------------

it('bloquear cierra el chat para las dos partes sin decirle al bloqueado quién lo hizo', function () {
    $rosa = rbcToken($this->rosa);
    $luis = rbcToken($this->luis);

    $respuesta = comoDispositivo($rosa)->postJson('/api/solicitudes/31/bloquear')->assertCreated();
    $respuesta->assertJsonPath('bloqueo.solicitud_id', 31)->assertJsonPath('bloqueo.contraparte', 'Proveedor Siete');
    $bloqueoId = $respuesta->json('bloqueo.id');

    comoDispositivo($rosa)->getJson('/api/solicitudes/31/mensajes')->assertOk()
        ->assertJsonPath('solo_lectura', true)->assertJsonPath('cerrado_por_bloqueo', true)->assertJsonPath('bloqueaste', true)
        ->assertJsonPath('bloqueo_id', $bloqueoId)->assertJsonPath('puede_bloquear', false);
    comoDispositivo($luis)->getJson('/api/solicitudes/31/mensajes')->assertOk()
        ->assertJsonPath('solo_lectura', true)->assertJsonPath('cerrado_por_bloqueo', true)->assertJsonPath('bloqueaste', false)->assertJsonPath('bloqueo_id', null);

    foreach ([$rosa, $luis] as $token) {
        comoDispositivo($token)->postJson('/api/solicitudes/31/mensajes', ['uuid_cliente' => (string) Str::uuid(), 'texto' => 'Hola'])->assertConflict()->assertJsonPath('codigo', 'chat_cerrado');
    }
    // El servicio adjudicado sigue: el bloqueo no lo cambia.
    expect(DB::table('sol_solicitudes_servicio')->where('id', 31)->value('estado'))->toBe('adjudicada');
});

it('bloquear es idempotente aunque lo intente la otra parte, y reportar sigue disponible con el chat cerrado', function () {
    $mensaje = rbcMensaje($this->luis->id, 'proveedor', 'Hola');

    comoDispositivo(rbcToken($this->rosa))->postJson('/api/solicitudes/31/bloquear')->assertCreated();
    comoDispositivo(rbcToken($this->rosa))->postJson('/api/solicitudes/31/bloquear')->assertOk();
    comoDispositivo(rbcToken($this->luis))->postJson('/api/solicitudes/31/bloquear')->assertOk();
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte())->assertCreated();

    expect(Bloqueo::query()->count())->toBe(1);
});

it('un ajeno no puede bloquear ni ver ni deshacer los bloqueos de otros', function () {
    comoDispositivo(rbcToken($this->beto))->postJson('/api/solicitudes/31/bloquear')->assertNotFound();
    comoDispositivo(rbcToken($this->rosa))->postJson('/api/solicitudes/31/bloquear')->assertCreated();
    $id = Bloqueo::query()->value('id');

    comoDispositivo(rbcToken($this->beto))->getJson('/api/bloqueos')->assertOk()->assertJsonCount(0, 'bloqueos');
    comoDispositivo(rbcToken($this->luis))->getJson('/api/bloqueos')->assertOk()->assertJsonCount(0, 'bloqueos');
    comoDispositivo(rbcToken($this->beto))->postJson("/api/bloqueos/{$id}/desbloquear")->assertNotFound();
    comoDispositivo(rbcToken($this->luis))->postJson("/api/bloqueos/{$id}/desbloquear")->assertNotFound();

    expect(Bloqueo::query()->where('vigente', 1)->count())->toBe(1);
});

it('lista los bloqueos propios y desbloquear reabre el chat; un nuevo bloqueo del par es posible después', function () {
    $rosa = rbcToken($this->rosa);
    $id = comoDispositivo($rosa)->postJson('/api/solicitudes/31/bloquear')->assertCreated()->json('bloqueo.id');

    comoDispositivo($rosa)->getJson('/api/bloqueos')->assertOk()->assertJsonCount(1, 'bloqueos')->assertJsonPath('bloqueos.0.contraparte', 'Proveedor Siete');

    comoDispositivo($rosa)->postJson("/api/bloqueos/{$id}/desbloquear")->assertOk()->assertJsonPath('bloqueo.id', $id);
    comoDispositivo($rosa)->postJson("/api/bloqueos/{$id}/desbloquear")->assertOk();
    comoDispositivo($rosa)->getJson('/api/bloqueos')->assertOk()->assertJsonCount(0, 'bloqueos');
    comoDispositivo($rosa)->getJson('/api/solicitudes/31/mensajes')->assertOk()->assertJsonPath('solo_lectura', false)->assertJsonPath('cerrado_por_bloqueo', false);
    comoDispositivo($rosa)->postJson('/api/solicitudes/31/mensajes', ['uuid_cliente' => (string) Str::uuid(), 'texto' => 'Hola'])->assertCreated();

    comoDispositivo(rbcToken($this->luis))->postJson('/api/solicitudes/31/bloquear')->assertCreated();
    expect(Bloqueo::query()->count())->toBe(2)->and(Bloqueo::query()->where('vigente', 1)->count())->toBe(1);
});

// --- Panel ---------------------------------------------------------------------------------

it('la cola del panel exige permiso y lista lo abierto', function () {
    $mensaje = rbcMensaje($this->luis->id, 'proveedor', 'Eres un inútil');
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte())->assertCreated();

    rbcEntrarAlPanel($this, $this->admin, 'ciego');
    $this->get('/panel/reportes-chat')->assertForbidden();

    rbcEntrarAlPanel($this, $this->admin, 'lector');
    $this->get('/panel/reportes-chat')->assertOk()->assertSee('Rosa')->assertSee('Acoso o insultos')->assertDontSee('Eres un inútil');

    rbcEntrarAlPanel($this, $this->admin);
    $this->get('/panel/reportes-chat?estado=resuelto')->assertOk()->assertDontSee('Acoso o insultos');
});

it('la ficha muestra solo lo reportado y su contexto, y deja constancia de la lectura', function () {
    $antes = collect(range(1, 12))->map(fn (int $n) => rbcMensaje($this->rosa->id, 'cliente', "Antes {$n}"));
    $reportado = rbcMensaje($this->luis->id, 'proveedor', 'Eres un inútil');
    $despues = collect(range(1, 12))->map(fn (int $n) => rbcMensaje($this->rosa->id, 'cliente', "Despues {$n}"));
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$reportado->id}/reportar", rbcReporte())->assertCreated();
    $reporte = Reporte::query()->firstOrFail();

    rbcEntrarAlPanel($this, $this->admin, 'ciego');
    $this->get("/panel/reportes-chat/{$reporte->id}")->assertForbidden();

    rbcEntrarAlPanel($this, $this->admin, 'lector');
    $pagina = $this->get("/panel/reportes-chat/{$reporte->id}")->assertOk();
    $pagina->assertSee('Eres un inútil')->assertSee('Antes 12')->assertSee('Antes 3')->assertDontSee('Antes 2<')->assertSee('Despues 10')->assertDontSee('Despues 11');

    $lectura = DB::table('plt_bitacoras')->where('tabla', 'neg_reportes')->where('registro_id', $reporte->id)->where('accion', 'descargado')->first();
    expect($lectura)->not->toBeNull()->and($lectura->usuario_id)->toBe($this->admin->id)->and($lectura->despues)->not->toContain('inútil');
});

it('la ficha de la conversación reportada muestra los últimos 50 mensajes', function () {
    foreach (range(1, 55) as $n) {
        rbcMensaje($this->luis->id, 'proveedor', "Mensaje numero {$n}x");
    }
    comoDispositivo(rbcToken($this->rosa))->postJson('/api/solicitudes/31/chat/reportar', rbcReporte())->assertCreated();
    $reporte = Reporte::query()->firstOrFail();

    rbcEntrarAlPanel($this, $this->admin);
    $this->get("/panel/reportes-chat/{$reporte->id}")->assertOk()->assertSee('Mensaje numero 55x')->assertSee('Mensaje numero 6x')->assertDontSee('Mensaje numero 5x');
});

it('resolver exige permiso y motivo, cierra el acceso de soporte y libera el reporte', function () {
    $mensaje = rbcMensaje($this->luis->id, 'proveedor', 'Eres un inútil');
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte())->assertCreated();
    $reporte = Reporte::query()->firstOrFail();

    rbcEntrarAlPanel($this, $this->admin, 'lector');
    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'sin_lugar', 'motivo' => 'No procede'])->assertForbidden();

    rbcEntrarAlPanel($this, $this->admin);
    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'sin_lugar', 'motivo' => ''])->assertSessionHasErrors('motivo');
    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'inventada', 'motivo' => 'No procede'])->assertSessionHasErrors('resolucion');
    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'advertencia', 'motivo' => 'Lenguaje inapropiado'])->assertRedirect(route('panel.reportes-chat.index'));

    $reporte->refresh();
    expect($reporte->estado->value)->toBe('resuelto')->and($reporte->resolucion->value)->toBe('advertencia')->and($reporte->resolucion_motivo)->toBe('Lenguaje inapropiado')
        ->and($reporte->resuelto_por)->toBe($this->admin->id)->and($reporte->clave_abierta)->toBeNull();

    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'sin_lugar', 'motivo' => 'Otra vez'])->assertRedirect()->assertSessionHasErrors('estado');
    $this->get("/panel/reportes-chat/{$reporte->id}")->assertOk()->assertDontSee('Eres un inútil');

    // Resuelto: quien reportó puede volver a reportar lo mismo.
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte())->assertCreated();
    expect(Reporte::query()->count())->toBe(2);
});

it('resolver avisa a quien reportó que se revisó, sin la resolución ni el motivo', function () {
    Event::fake([ReporteDelChatRevisado::class]);
    $mensaje = rbcMensaje($this->luis->id, 'proveedor', 'Eres un inútil');
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte())->assertCreated();
    $reporte = Reporte::query()->firstOrFail();
    rbcEntrarAlPanel($this, $this->admin);

    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'advertencia', 'motivo' => 'Lenguaje inapropiado'])->assertRedirect();

    Event::assertDispatchedTimes(ReporteDelChatRevisado::class, 1);
    Event::assertDispatched(ReporteDelChatRevisado::class, fn (ReporteDelChatRevisado $e): bool => $e->reporteId === $reporte->id
        && $e->solicitudId === $reporte->solicitud_id && $e->reportanteUsuarioId === $this->rosa->id
        && ! str_contains(json_encode(get_object_vars($e), JSON_THROW_ON_ERROR), 'advertencia'));
});

it('resolver con contenido ocultado oculta el mensaje y la foto en el chat de las dos partes', function () {
    $mensaje = rbcMensaje($this->luis->id, 'proveedor', 'Eres un inútil');
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$mensaje->id}/reportar", rbcReporte())->assertCreated();
    $reporte = Reporte::query()->firstOrFail();

    rbcEntrarAlPanel($this, $this->admin);
    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'contenido_ocultado', 'motivo' => 'Insulto directo'])->assertRedirect();

    foreach ([$this->rosa, $this->luis] as $cuenta) {
        $visto = collect(comoDispositivo(rbcToken($cuenta))->getJson('/api/solicitudes/31/mensajes')->assertOk()->json('mensajes'))->firstWhere('id', $mensaje->id);
        expect($visto['oculto'])->toBeTrue()->and($visto['texto'])->toBe('Mensaje oculto por moderación.')->and($visto['url'])->toBeNull();
    }
});

it('no se puede ocultar el contenido de un reporte de conversación', function () {
    rbcMensaje($this->luis->id, 'proveedor', 'Hola');
    comoDispositivo(rbcToken($this->rosa))->postJson('/api/solicitudes/31/chat/reportar', rbcReporte())->assertCreated();
    $reporte = Reporte::query()->firstOrFail();

    rbcEntrarAlPanel($this, $this->admin);
    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'contenido_ocultado', 'motivo' => 'Insulto'])->assertSessionHasErrors('estado');

    expect($reporte->refresh()->estado->value)->toBe('abierto');
});

it('la foto reportada solo se sirve a quien ve reportes, dentro del rango y con el reporte abierto', function () {
    $foto = rbcMensaje($this->luis->id, 'proveedor', 'Mira', 'foto');
    $ajena = rbcMensaje($this->luis->id, 'proveedor', 'Otra', 'foto');
    $disco = (string) config('medios.disco', 'local');
    Storage::disk($disco)->put($foto->archivo, 'jpg');
    comoDispositivo(rbcToken($this->rosa))->postJson("/api/mensajes/{$foto->id}/reportar", rbcReporte())->assertCreated();
    $reporte = Reporte::query()->firstOrFail();

    rbcEntrarAlPanel($this, $this->admin, 'ciego');
    $this->get("/panel/reportes-chat/{$reporte->id}/fotos/{$foto->id}")->assertForbidden();

    rbcEntrarAlPanel($this, $this->admin, 'lector');
    $this->get("/panel/reportes-chat/{$reporte->id}/fotos/{$foto->id}")->assertOk();
    $this->get("/panel/reportes-chat/{$reporte->id}/fotos/99999")->assertNotFound();

    rbcEntrarAlPanel($this, $this->admin);
    $this->post("/panel/reportes-chat/{$reporte->id}/resolver", ['resolucion' => 'sin_lugar', 'motivo' => 'No procede'])->assertRedirect();
    $this->get("/panel/reportes-chat/{$reporte->id}/fotos/{$foto->id}")->assertNotFound();
});
