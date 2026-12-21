<?php

use App\Dominios\Compartido\Contratos\Eventos\SolicitudDeCambioDeDatosResuelta;
use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaCambioDeDatosResuelto;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Cola del panel de las solicitudes de cambio de datos personales (ADR 0088, segundo paso): listar, ver el antes y el
 * después, aprobar (aplica los datos) y rechazar con motivo, con los permisos reales del rol activo. La solicitud nace por
 * la API de la app, como en producción.
 */

const UUID_PANEL_DATOS = '3c4d5e6f-7a8b-4c9d-8e0f-1a2b3c4d5e6f';

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();
    RateLimiter::clear('registro-publico');
    Cache::flush();
    Event::fake([ProveedorRegistrado::class, SolicitudDeCambioDeDatosResuelta::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'agrega_correo_verificado_en_a_sec_usuarios',
        'agrega_datos_editados_en_a_sec_usuarios',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'create_sec_usuario_preferencias_table',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_menus_table',
        'create_sec_tokens_dispositivo_table',
        'create_sec_eliminaciones_table',
        'create_sec_solicitudes_cambio_datos_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table',
        'create_flo_drones_table',
        'agrega_verificacion_de_cliente', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_cuenta_en_espera_a_sol_clientes',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_cal_restricciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_solicitudes_cambio_datos', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_eliminaciones', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();

    // Un rol del panel que ve la cola pero no resuelve.
    $lector = SecRole::query()->create(['name' => 'lector', 'description' => 'Rol de prueba', 'ambito' => 'panel', 'state' => true]);
    DB::table('sec_rol_permisos')->insert(['rol_id' => $lector->id, 'permiso_id' => DB::table('sec_permisos')->where('code', 'seguridad.solicitud_datos.ver')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

    $this->admin = cdpCuentaPanel('ana.panel', 'administrador');
    $this->lector = cdpCuentaPanel('leo.panel', 'lector');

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

    // Rosa edita libre, la oficina aprueba su cuenta y después pide otro cambio por la API, como en la app (ADR 0093).
    $sesion = cdpSesionDeCliente('rosa', '7654321');
    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['nombres' => 'Rosa', 'apellidos' => 'Condori Vargas', 'documento_identidad' => ['tipo' => 'ci', 'numero' => '7654322']])->assertOk();
    DB::table('sol_clientes')->update(['estado' => 'aprobado', 'aprobado_en' => now()]);
    $this->solicitudId = (int) $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', [
        'motivo' => 'Me equivoqué en el apellido materno',
        'datos' => ['nombres' => 'Rosa', 'apellidos' => 'Condori Quispe', 'documento_identidad' => ['tipo' => 'ci', 'numero' => '7654322']],
    ])->assertCreated()->json('solicitud.id');
    $this->rosaId = (int) DB::table('sec_usuarios')->where('username', 'rosa')->value('id');
    app('auth')->forgetGuards();
});

function cdpCuentaPanel(string $username, string $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => 'panel', 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert([
        'usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return SecUser::query()->findOrFail($id);
}

function cdpEntrar(object $prueba, SecUser $cuenta, string $rol = 'administrador'): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', $rol)->value('id')]);
}

function cdpSesionDeCliente(string $usuario, string $documento): string
{
    Autorregistro::cliente([
        'email' => "{$usuario}@correo.test", 'nombre' => 'Rosa Condori Vargas', 'username' => $usuario, 'password' => 'Clave1234',
        'telefono' => '+59171234567', 'nombres' => 'Rosa', 'apellidos' => 'Condori Vargas',
        'tipo' => 'persona', 'documento_tipo' => 'ci', 'documento_numero' => $documento,
    ]);

    return SesionDeApp::token($usuario, UUID_PANEL_DATOS, (int) DB::table('sec_roles')->where('name', 'cliente')->value('id'));
}

it('manda al login a quien no tiene sesión del panel', function (string $metodo, string $ruta) {
    $this->call($metodo, $ruta)->assertRedirect();
})->with([
    ['GET', '/panel/verificacion/cambios-de-datos'],
    ['GET', '/panel/verificacion/cambios-de-datos/1'],
    ['POST', '/panel/verificacion/cambios-de-datos/1/aprobar'],
    ['POST', '/panel/verificacion/cambios-de-datos/1/rechazar'],
]);

it('lista las solicitudes, primero las pendientes, con filtro por estado', function () {
    cdpEntrar($this, $this->admin);

    $this->get('/panel/verificacion/cambios-de-datos')->assertOk()->assertSee('Rosa Condori Vargas')->assertSee('Pendiente')->assertSee('Apellidos');
    $this->get('/panel/verificacion/cambios-de-datos?estado=aprobada')->assertOk()->assertDontSee('Rosa Condori Vargas');
});

it('la ficha muestra la persona, su cuenta, el motivo y el antes y el después', function () {
    cdpEntrar($this, $this->admin);

    $this->get("/panel/verificacion/cambios-de-datos/{$this->solicitudId}")
        ->assertOk()
        ->assertSee('Me equivoqué en el apellido materno')
        ->assertSee('Cliente')
        ->assertSeeInOrder(['Apellidos', 'Condori Vargas', 'Condori Quispe'])
        ->assertSee('Aprobar')
        ->assertSee('Rechazar');

    $this->get('/panel/verificacion/cambios-de-datos/999999')->assertNotFound();
});

it('aprobar aplica los datos propuestos y avisa a la persona', function () {
    cdpEntrar($this, $this->admin);

    $this->post("/panel/verificacion/cambios-de-datos/{$this->solicitudId}/aprobar")->assertRedirect('/panel/verificacion/cambios-de-datos');

    expect(DB::table('sec_solicitudes_cambio_datos')->where('id', $this->solicitudId)->value('estado'))->toBe('aprobada')
        ->and(DB::table('sec_personas')->value('apellidos'))->toBe('Condori Quispe');

    Event::assertDispatched(SolicitudDeCambioDeDatosResuelta::class, fn ($e): bool => $e->solicitudId === $this->solicitudId && $e->usuarioId === $this->rosaId && $e->aprobada);
});

it('rechazar sin motivo responde 422 y con motivo lo guarda y avisa a la persona', function () {
    cdpEntrar($this, $this->admin);

    $this->postJson("/panel/verificacion/cambios-de-datos/{$this->solicitudId}/rechazar", ['motivo' => ''])->assertStatus(422)->assertJsonValidationErrors('motivo');
    expect(DB::table('sec_solicitudes_cambio_datos')->where('id', $this->solicitudId)->value('estado'))->toBe('pendiente');

    $this->post("/panel/verificacion/cambios-de-datos/{$this->solicitudId}/rechazar", ['motivo' => 'El documento no coincide con la selfie'])->assertRedirect('/panel/verificacion/cambios-de-datos');

    expect(DB::table('sec_solicitudes_cambio_datos')->where('id', $this->solicitudId)->value('motivo_rechazo'))->toBe('El documento no coincide con la selfie')
        ->and(DB::table('sec_personas')->value('apellidos'))->toBe('Condori Vargas');

    Event::assertDispatched(SolicitudDeCambioDeDatosResuelta::class, fn ($e): bool => ! $e->aprobada && $e->motivoRechazo === 'El documento no coincide con la selfie');
});

it('sin permiso responde 403: quien no ve no lista, y quien solo ve no resuelve', function () {
    cdpEntrar($this, $this->lector, 'lector');

    $this->get('/panel/verificacion/cambios-de-datos')->assertOk();
    $this->get("/panel/verificacion/cambios-de-datos/{$this->solicitudId}")->assertOk()->assertDontSee('solicitud-aprobar-form');
    $this->post("/panel/verificacion/cambios-de-datos/{$this->solicitudId}/aprobar")->assertForbidden();
    $this->post("/panel/verificacion/cambios-de-datos/{$this->solicitudId}/rechazar", ['motivo' => 'No corresponde'])->assertForbidden();

    DB::table('sec_rol_permisos')->where('rol_id', SecRole::query()->where('name', 'lector')->value('id'))->delete();
    $this->get('/panel/verificacion/cambios-de-datos')->assertForbidden();
    $this->get("/panel/verificacion/cambios-de-datos/{$this->solicitudId}")->assertForbidden();

    expect(DB::table('sec_solicitudes_cambio_datos')->where('id', $this->solicitudId)->value('estado'))->toBe('pendiente');
});

it('una solicitud ya resuelta responde 409 al resolverla de nuevo', function () {
    cdpEntrar($this, $this->admin);

    $this->post("/panel/verificacion/cambios-de-datos/{$this->solicitudId}/aprobar")->assertRedirect();
    $this->post("/panel/verificacion/cambios-de-datos/{$this->solicitudId}/aprobar")->assertStatus(409);
    $this->post("/panel/verificacion/cambios-de-datos/{$this->solicitudId}/rechazar", ['motivo' => 'Ya no corresponde'])->assertStatus(409);
});

it('el aviso va solo a la persona, con el motivo del rechazo y hacia su solicitud', function () {
    $regla = new ReglaCambioDeDatosResuelto;

    $rechazo = $regla->armar(new SolicitudDeCambioDeDatosResuelta(7, 42, false, 'No coincide'));
    expect($rechazo->tipo)->toBe(TipoNotificacion::CambioDeDatosRechazado)
        ->and($rechazo->parametros)->toBe(['motivo' => 'No coincide'])
        ->and($rechazo->recurso)->toBe(RecursoNotificable::SolicitudCambioDatos)
        ->and($rechazo->recursoId)->toBe(7)
        ->and($rechazo->claveEvento)->toBe('cambio_de_datos_rechazado:7');

    expect($regla->armar(new SolicitudDeCambioDeDatosResuelta(7, 42, true, null))->tipo)->toBe(TipoNotificacion::CambioDeDatosAprobado);
});
