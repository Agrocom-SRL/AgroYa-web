<?php

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionTotalImposible;
use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Flota\Contratos\AprobacionTotalDeFlota;
use App\Dominios\Proveedores\Aplicacion\AprobarTodoDelOperador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Solicitudes\Aplicacion\AprobarTodoDelCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;
use Tests\Soporte\Ubicaciones;

/*
 * «Aprobar todo» (ADR 0103): el administrador aprueba de una vez la cuenta, sus documentos y sus drones, sin que falte nada para
 * poder trabajar. Contra el esquema y las rutas reales (SQLite en memoria).
 */

const AT_ADMIN = 9100;
const AT_OPERADOR = 9101;
const AT_CLIENTE = 9102;

/** @param  list<string>|null  $nuevos */
function atPermisos(?array $nuevos = null): array
{
    static $permisos = [];

    return $permisos = $nuevos ?? $permisos;
}

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();

    Esquema::migrar([
        'create_plt_bitacoras_table', 'create_sec_personas_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table',
        'create_sec_roles_table', 'create_sec_permisos_table', 'create_sec_rol_permisos_table', 'create_sec_usuario_roles_table', 'create_sec_menus_table',
        'create_sec_tokens_dispositivo_table', 'create_sec_eliminaciones_table', 'create_sec_codigos_verificacion_table',
        'create_ntf_dispositivos_table', 'agrega_app_y_sesion_a_ntf_dispositivos', 'create_ntf_notificaciones_table',
        'create_sol_clientes_table', 'create_prv_proveedores_table', 'create_prv_operadores_table', 'create_prv_auxiliares_table',
        'agrega_verificacion_por_oficina_a_prv_operadores', 'agrega_cuenta_en_espera_a_prv_operadores',
        'create_prv_documentos_table', 'agrega_verificacion_de_cliente', 'renombra_prv_documentos_a_ver_documentos', 'create_prv_cambios_estado_table',
        'create_flo_drones_table', 'create_flo_equipos_table', 'create_flo_dron_fotos_table', 'create_flo_dron_cambios_estado_table',
        'create_sol_cultivos_table', 'agrega_categoria_a_sol_cultivos', 'agrega_cuenta_en_espera_a_sol_clientes',
        'create_sol_cliente_cambios_estado_table', 'create_sol_cliente_contactos_table', 'create_sol_terrenos_table', 'create_sol_terreno_fotos_table',
        'create_sol_solicitudes_servicio_table', 'create_sol_solicitud_cambios_estado_table',
        'create_neg_ofertas_table', 'create_neg_cancelaciones_table', 'create_neg_mensajes_table', 'create_neg_preferencias_table',
        ...Esquema::PENALIZACIONES,
        ...Autorregistro::MIGRACIONES,
    ]);
    Ubicaciones::sembrar();
    (new SeguridadSeeder)->run();

    $ahora = now();
    foreach ([AT_ADMIN => ['oficina', 'interno', 'panel'], AT_OPERADOR => ['pedro.piloto', 'externo', 'proveedor'], AT_CLIENTE => ['ana.cliente', 'externo', 'cliente']] as $id => [$usuario, $tipo, $cuenta]) {
        DB::table('sec_usuarios')->insert(['id' => $id, 'name' => ucfirst($usuario), 'username' => $usuario, 'password' => 'x', 'type' => $tipo, 'tipo_cuenta' => $cuenta, 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
    foreach ([AT_OPERADOR => 'operador', AT_CLIENTE => 'cliente'] as $id => $rol) {
        DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => AT_OPERADOR, 'tipo' => 'independiente', 'razon_social' => 'Pedro Piloto', 'documento_fiscal' => '1234567', 'telefono' => '+59170099887', 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert(['id' => 5, 'proveedor_id' => 1, 'usuario_id' => AT_OPERADOR, 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => AT_CLIENTE, 'tipo' => 'persona', 'razon_social' => 'Ana Cliente', 'telefono' => '+59170011122', 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora]);

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, atPermisos(), true);
        }

        public function cascara(Request $request): array
        {
            return ['menu' => [], 'roles' => collect(), 'rolActivoId' => 1, 'activeRoleLabel' => 'Administrador', 'userName' => 'Prueba', 'tema' => 'light', 'zonaHoraria' => null, 'notifications' => [], 'menuBadges' => [], 'version' => 'prueba'];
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
    atPermisos(['proveedores.operador.ver', 'proveedores.operador.aprobar', 'flota.dron.ver', 'solicitudes.cliente.ver', 'solicitudes.cliente.aprobar']);

    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class]);
});

function atDron(string $modelo = 'T40', ?int $registradoPor = null): int
{
    $id = app(RegistrarDron::class)->ejecutar(AT_OPERADOR, ['marca' => 'DJI', 'modelo' => $modelo, 'capacidad_tanque_l' => '40.00'])->id;
    DB::table('flo_drones')->where('id', $id)->update(['created_by' => $registradoPor]);

    return $id;
}

function atFoto(int $dronId, string $estado): int
{
    return DB::table('flo_dron_fotos')->insertGetId(['dron_id' => $dronId, 'archivo' => 'x.jpg', 'estado' => $estado, 'created_at' => now(), 'updated_at' => now()]);
}

function atDocumento(string $sujeto, int $id, string $tipo, string $estado, ?string $motivo = null): int
{
    return DB::table('ver_documentos')->insertGetId(['sujeto_tipo' => $sujeto, 'sujeto_id' => $id, 'tipo' => $tipo, 'archivo_ref' => 'x.jpg', 'mime' => 'image/jpeg', 'bytes' => 10, 'estado' => $estado, 'motivo_rechazo' => $motivo, 'subido_por' => AT_ADMIN, 'created_at' => now(), 'updated_at' => now()]);
}

function atAprobar(?string $motivo = null): bool
{
    return app(AprobarTodoDelOperador::class)->ejecutar(5, AT_ADMIN, $motivo);
}

function atApi(int $cuenta): object
{
    $token = SesionDeApp::token($cuenta);
    app('auth')->forgetGuards();

    return test()->withHeader('Authorization', "Bearer {$token}");
}

function atOfertar(): object
{
    $ahora = now();
    DB::table('sol_clientes')->where('id', 1)->update(['estado' => 'aprobado']);
    DB::table('sol_terrenos')->insertOrIgnore(['id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote', 'hectareas' => '100', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'geometria' => json_encode(['type' => 'Point', 'coordinates' => [-60.8, -17.8]]), 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('sol_solicitudes_servicio')->insertOrIgnore(['id' => 1, 'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'producto_indicado' => 'Glifosato', 'cultivo' => 'Soya', 'hectareas_solicitadas' => '80', 'precio_ha_propuesto' => '125', 'monto_estimado' => '10000', 'estado' => 'abierta', 'created_at' => $ahora, 'updated_at' => $ahora]);

    return atApi(AT_OPERADOR)->postJson('/api/solicitudes/1/ofertas', ['uuid_cliente' => (string) Str::uuid(), 'tipo' => 'acepta_propuesta']);
}

it('sin documentos ni fotos, y con el dron cargado por el mismo administrador, deja al operador ofertando de verdad', function () {
    $dron = atDron(registradoPor: AT_ADMIN);
    atOfertar()->assertStatus(403);

    expect(atAprobar())->toBeTrue();

    expect(DB::table('prv_operadores')->value('estado'))->toBe('aprobado')
        ->and(DB::table('prv_proveedores')->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_drones')->where('id', $dron)->value('estado'))->toBe('aprobado')
        ->and((int) DB::table('prv_operadores')->value('verificada_por_oficina_por'))->toBe(AT_ADMIN)
        ->and(DB::table('flo_dron_cambios_estado')->where('dron_id', $dron)->latest('id')->value('motivo'))->toContain(__('aprobacion.constancia.propio'));

    atOfertar()->assertSuccessful();

    atApi(AT_OPERADOR)->getJson('/api/cuenta/mis-datos')->assertOk()
        ->assertJsonPath('datos.siguiente_paso', 'listo')
        ->assertJsonPath('datos.requisitos.0.estado', 'sin_subir')
        ->assertJsonPath('datos.drones', [['id' => $dron, 'nombre' => 'DJI T40', 'estado' => 'aprobado', 'fotos' => 0, 'faltan_fotos' => true, 'principal' => true]])
        ->assertJsonPath('datos.aptitud', ['apto' => true, 'motivos' => []]);
});

it('repara una cuenta ya aprobada cuyo dron quedó pendiente, y repetirlo no cambia nada', function () {
    $dron = atDron();
    foreach (['prv_operadores', 'prv_proveedores'] as $tabla) {
        DB::table($tabla)->update(['estado' => 'aprobado']);
    }
    $rechazo = atOfertar()->assertStatus(422)->assertJsonPath('codigo', 'equipo_no_apto');
    expect($rechazo->json('message'))->toContain('Todavía no puedes ofertar.');

    expect(atAprobar('Lo conozco'))->toBeTrue()
        ->and(DB::table('flo_drones')->where('id', $dron)->value('estado'))->toBe('aprobado');
    atOfertar()->assertSuccessful();

    $historial = fn (): array => [DB::table('prv_cambios_estado')->count(), DB::table('flo_dron_cambios_estado')->count(), DB::table('plt_bitacoras')->count()];
    $antes = $historial();
    expect(atAprobar())->toBeFalse()->and($historial())->toBe($antes);
});

it('un dron registrado después de aprobar la cuenta queda pendiente solo él, y el operador sigue trabajando', function () {
    $aprobado = atDron();
    atAprobar();
    $nuevo = atDron('T50');

    expect(DB::table('prv_operadores')->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_drones')->where('id', $nuevo)->value('estado'))->toBe('pendiente')
        ->and(DB::table('flo_equipos')->whereNull('vigente_hasta')->whereNull('deleted_at')->pluck('dron_id')->all())->toBe([$aprobado]);
    atOfertar()->assertSuccessful();
    atApi(AT_OPERADOR)->getJson('/api/cuenta/mis-datos')->assertJsonPath('datos.siguiente_paso', 'listo')->assertJsonPath('datos.aptitud.apto', true);

    expect(atAprobar())->toBeTrue()->and(DB::table('flo_drones')->where('id', $nuevo)->value('estado'))->toBe('aprobado');
});

it('aprueba también lo rechazado, y el resumen lo dice antes', function () {
    $dron = atDron();
    DB::table('flo_drones')->update(['estado' => 'rechazado']);
    DB::table('prv_operadores')->update(['estado' => 'rechazado']);
    DB::table('prv_proveedores')->update(['estado' => 'rechazado']);
    $foto = atFoto($dron, 'rechazada');
    $documento = atDocumento('operador', 5, 'selfie', 'rechazado', 'Está borrosa');

    $resumen = app(AprobarTodoDelOperador::class)->resumen(Operador::query()->findOrFail(5));
    expect(implode('|', $resumen->porAprobar))->toContain('Dron DJI T40 (rechazado antes)')->toContain('La cuenta (rechazado antes)')
        ->and($resumen->faltan)->toHaveCount(2);

    atAprobar();

    expect(DB::table('prv_operadores')->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_drones')->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_dron_fotos')->where('id', $foto)->value('estado'))->toBe('aprobada')
        ->and(DB::table('ver_documentos')->where('id', $documento)->value('estado'))->toBe('aprobado');
    atOfertar()->assertSuccessful();
});

it('no toca una cuenta suspendida ni un dron suspendido', function () {
    $suspendido = atDron();
    atDron('T50');
    DB::table('flo_drones')->where('id', $suspendido)->update(['estado' => 'suspendido']);
    atAprobar();
    expect(DB::table('flo_drones')->where('id', $suspendido)->value('estado'))->toBe('suspendido');

    DB::table('prv_operadores')->update(['estado' => 'suspendido']);
    expect(fn () => atAprobar())->toThrow(AprobacionTotalImposible::class)
        ->and(DB::table('prv_operadores')->value('estado'))->toBe('suspendido');
});

it('si algo falla al final, no queda nada aprobado', function () {
    $dron = atDron();
    atDocumento('operador', 5, 'selfie', 'en_revision');
    app()->instance(AprobacionTotalDeFlota::class, new class implements AprobacionTotalDeFlota
    {
        public function aprobarTodo(int $operadorId, int $actorUsuarioId, ?string $motivo): array
        {
            throw AprobacionTotalImposible::por('Sin equipo.');
        }
    });

    expect(fn () => atAprobar())->toThrow(AprobacionTotalImposible::class, 'Sin equipo.');

    expect(DB::table('prv_operadores')->value('estado'))->toBe('pendiente')
        ->and(DB::table('prv_proveedores')->value('estado'))->toBe('pendiente')
        ->and(DB::table('ver_documentos')->value('estado'))->toBe('en_revision')
        ->and(DB::table('flo_drones')->where('id', $dron)->value('estado'))->toBe('pendiente')
        ->and(DB::table('prv_cambios_estado')->count())->toBe(0);
});

it('mis-datos explica qué le falta al operador sin mostrar el motivo interno de la oficina', function () {
    atDocumento('operador', 5, 'selfie', 'en_revision');
    atDocumento('operador', 5, 'cedula_anverso', 'rechazado', 'Está borrosa');

    $respuesta = atApi(AT_OPERADOR)->getJson('/api/cuenta/mis-datos')->assertOk()
        ->assertJsonPath('datos.requisitos', [
            ['codigo' => 'selfie', 'estado' => 'pendiente_verificacion', 'motivo_rechazo' => null],
            ['codigo' => 'cedula_anverso', 'estado' => 'rechazado', 'motivo_rechazo' => 'Está borrosa'],
            ['codigo' => 'cedula_reverso', 'estado' => 'sin_subir', 'motivo_rechazo' => null],
        ])
        ->assertJsonPath('datos.drones', [])
        ->assertJsonPath('datos.aptitud.apto', false);
    expect($respuesta->json('datos.aptitud.motivos'))->toContain('operador_no_aprobado')->toContain('sin_dron');

    atDron();
    atAprobar('Nota interna de la oficina');
    expect(atApi(AT_OPERADOR)->getJson('/api/cuenta/mis-datos')->assertOk()->getContent())->not->toContain('Nota interna')
        ->and(DB::table('ntf_notificaciones')->get()->toJson())->not->toContain('Nota interna');
});

it('la ficha del operador muestra sus drones y la confirmación, y el botón aprueba todo', function () {
    $dron = atDron();
    $this->actingAs(SecUser::query()->findOrFail(AT_ADMIN), 'interno');

    $html = $this->get('/panel/cuentas/operadores/5')->assertOk()
        ->assertSee(__('aprobacion.total.boton'))
        ->assertSee(__('flota.del_operador.titulo'))
        ->assertSee('Fotos del dron DJI T40')
        ->assertSee(route('panel.cuentas.drones.show', $dron), false)
        ->getContent();
    preg_match('/name="huella" value="([a-f0-9]{40})"/', (string) $html, $huella);

    // Con otra huella, lo que se mostró ya no es lo que hay: no aprueba.
    $this->post('/panel/cuentas/operadores/5/aprobar-todo', ['huella' => 'vieja'])->assertSessionHasErrors('aprobacion');
    expect(DB::table('prv_operadores')->value('estado'))->toBe('pendiente');

    $this->post('/panel/cuentas/operadores/5/aprobar-todo', ['huella' => $huella[1]])
        ->assertRedirect('/panel/cuentas/operadores/5')->assertSessionHasNoErrors();
    expect(DB::table('flo_drones')->value('estado'))->toBe('aprobado');

    $this->get('/panel/cuentas/operadores/5')->assertOk()->assertDontSee('operador-aprobar-todo-modal');
});

it('sin el permiso de aprobar no se ofrece ni se acepta', function () {
    atPermisos(['proveedores.operador.ver', 'solicitudes.cliente.ver']);
    $this->actingAs(SecUser::query()->findOrFail(AT_ADMIN), 'interno');

    $this->get('/panel/cuentas/operadores/5')->assertOk()->assertDontSee(__('aprobacion.total.boton'))->assertDontSee(__('flota.del_operador.vacio_titulo'));
    $this->post('/panel/cuentas/operadores/5/aprobar-todo', ['huella' => 'x'])->assertForbidden();
    $this->post('/panel/cuentas/clientes/1/aprobar-todo', ['huella' => 'x'])->assertForbidden();

    // Aprobar también a la empresa pide además su permiso.
    atPermisos(['proveedores.operador.aprobar']);
    DB::table('prv_proveedores')->update(['tipo' => 'tercero']);
    $this->post('/panel/cuentas/operadores/5/aprobar-todo', ['huella' => 'x'])->assertForbidden();
    expect(DB::table('prv_operadores')->value('estado'))->toBe('pendiente');
});

it('aprueba al cliente con lo que tenga: en revisión, rechazado o sin subir', function () {
    atDocumento('cliente', 1, 'selfie', 'en_revision');
    atDocumento('cliente', 1, 'cedula_anverso', 'rechazado', 'Está borrosa');
    $this->actingAs(SecUser::query()->findOrFail(AT_ADMIN), 'interno');
    $huella = app(AprobarTodoDelCliente::class)->resumen(Cliente::query()->findOrFail(1))->huella();

    $this->get('/panel/cuentas/clientes/1')->assertOk()->assertSee(__('aprobacion.total.boton'))->assertSee($huella);
    $this->post('/panel/cuentas/clientes/1/aprobar-todo', ['huella' => $huella])->assertRedirect('/panel/cuentas/clientes/1')->assertSessionHasNoErrors();

    $cliente = Cliente::query()->findOrFail(1);
    expect($cliente->estado)->toBe(EstadoAprobacion::Aprobado)
        ->and($cliente->verificada_por_oficina_por)->toBe(AT_ADMIN)
        ->and(DB::table('ver_documentos')->where('estado', 'aprobado')->count())->toBe(2)
        ->and(app(AprobarTodoDelCliente::class)->ejecutar(1, AT_ADMIN))->toBeFalse();

    atApi(AT_CLIENTE)->getJson('/api/cuenta/mis-datos')->assertOk()
        ->assertJsonPath('datos.requisitos.2', ['codigo' => 'cedula_reverso', 'estado' => 'sin_subir', 'motivo_rechazo' => null])
        ->assertJsonPath('datos.drones', [])
        ->assertJsonPath('datos.aptitud', null);
});
