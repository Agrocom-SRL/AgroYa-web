<?php

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Flota\Aplicacion\RegistrarDron;
use App\Dominios\Flota\Aplicacion\ResolverAprobacionDron;
use App\Dominios\Flota\Contratos\EquiposDeOfertas;
use App\Dominios\Flota\Contratos\FlotaDeLaCuenta;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Aplicacion\Negociar;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Solicitudes\Aplicacion\ListarServiciosDelProveedor;
use App\Dominios\Solicitudes\Aplicacion\VerServicioDelProveedor;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;
use Tests\Soporte\Ubicaciones;

/*
 * El dron principal del operador (ADR 0105): lo elige el titular, uno solo por cuenta, sin tocar las ofertas ni los trabajos que
 * nacieron con otro. Contra el esquema y las rutas reales (SQLite en memoria).
 */

const DP_ADMIN = 9200;
const DP_TITULAR = 9201;
const DP_CLIENTE = 9202;
const DP_OTRO_TITULAR = 9203;
const DP_EMPLEADO = 9204;

beforeEach(function () {
    app()->setLocale('es');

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
        'create_sol_cliente_cambios_estado_table', 'crea_sec_contactos_referencia', 'create_sol_terrenos_table', 'create_sol_terreno_fotos_table',
        'create_sol_solicitudes_servicio_table', 'create_sol_solicitud_cambios_estado_table', 'create_cal_calificaciones_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas', 'create_neg_cancelaciones_table', 'create_neg_mensajes_table', 'create_neg_preferencias_table',
        ...Esquema::PENALIZACIONES,
        ...Autorregistro::MIGRACIONES,
    ]);
    Event::fake([AvisoDeNegociacion::class]);
    Ubicaciones::sembrar();
    (new SeguridadSeeder)->run();

    $marcas = ['created_at' => now(), 'updated_at' => now()];
    foreach ([DP_ADMIN => ['oficina', 'panel', null], DP_TITULAR => ['pedro.piloto', 'proveedor', 'proveedor'], DP_CLIENTE => ['ana.cliente', 'cliente', 'cliente'], DP_OTRO_TITULAR => ['otro.piloto', 'proveedor', 'proveedor'], DP_EMPLEADO => ['empleado.piloto', 'proveedor', 'operador']] as $id => [$usuario, $cuenta, $rol]) {
        DB::table('sec_usuarios')->insert(['id' => $id, 'name' => ucfirst($usuario), 'username' => $usuario, 'password' => 'x', 'type' => $cuenta === 'panel' ? 'interno' : 'externo', 'tipo_cuenta' => $cuenta, 'state' => true, ...$marcas]);
        if ($rol !== null) {
            DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), ...$marcas]);
        }
    }
    foreach ([1 => DP_TITULAR, 2 => DP_OTRO_TITULAR] as $id => $titular) {
        DB::table('prv_proveedores')->insert(['id' => $id, 'usuario_titular_id' => $titular, 'tipo' => 'independiente', 'nombre' => "Piloto {$id}", 'telefono' => null, 'estado' => 'aprobado', ...$marcas]);
        dpOperador($id * 5, $id, $titular);
    }
    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => DP_CLIENTE, 'nombre' => 'Ana Cliente', 'telefono' => '+59170011122', 'estado' => 'aprobado', 'verificada_por_oficina_en' => now(), 'verificada_por_oficina_por' => DP_ADMIN, ...$marcas]);
    DB::table('sol_terrenos')->insert(['id' => 1, 'cliente_id' => 1, 'nombre' => 'Lote', 'hectareas' => '100', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'geometria' => json_encode(['type' => 'Point', 'coordinates' => [-60.8, -17.8]]), ...$marcas]);
});

afterEach(fn () => Carbon::setTestNow());

function dpOperador(int $id, int $proveedorId, int $usuarioId): void
{
    DB::table('prv_operadores')->insert(['id' => $id, 'proveedor_id' => $proveedorId, 'usuario_id' => $usuarioId, 'estado' => 'aprobado', 'verificada_por_oficina_en' => now(), 'verificada_por_oficina_por' => DP_ADMIN, 'created_at' => now(), 'updated_at' => now()]);
}

function dpDron(string $modelo, bool $aprobado = true, int $titular = DP_TITULAR): int
{
    $id = app(RegistrarDron::class)->ejecutar($titular, ['marca' => 'DJI', 'modelo' => $modelo, 'capacidad_tanque_l' => '40.00'])->id;
    if ($aprobado) {
        dpResolver($id, AccionAprobacion::Aprobar);
    }

    return $id;
}

function dpResolver(int $dronId, AccionAprobacion $accion): void
{
    app(ResolverAprobacionDron::class)->ejecutar($dronId, $accion, DP_ADMIN, $accion === AccionAprobacion::Aprobar ? null : 'Revisión');
}

function dpApi(int $cuenta = DP_TITULAR): object
{
    $token = SesionDeApp::token($cuenta);
    app('auth')->forgetGuards();

    return test()->withHeader('Authorization', "Bearer {$token}");
}

function dpMarcar(int $dronId): TestResponse
{
    return dpApi()->putJson("/api/proveedores/drones/{$dronId}/principal");
}

/** @return list<int> los drones que la app ve como principales, iguales en los dos listados. */
function dpPrincipales(): array
{
    $lista = collect(dpApi()->getJson('/api/proveedores/drones')->assertOk()->json('data'))->where('principal', true)->pluck('id')->values()->all();
    $misDatos = collect(dpApi()->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos.drones'))->where('principal', true)->pluck('id')->values()->all();
    expect($misDatos)->toBe($lista);

    return $lista;
}

function dpSolicitud(int $id): int
{
    DB::table('sol_solicitudes_servicio')->insert(['id' => $id, 'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'herbicida', 'producto_indicado' => 'Glifosato', 'cultivo' => 'Soya', 'aporta_producto' => 'cliente', 'urgente' => false, 'hectareas_solicitadas' => '80', 'precio_ha_propuesto' => '125', 'monto_estimado' => '10000', 'ventana_desde' => now()->addDays(5)->toDateString(), 'ventana_hasta' => now()->addDays(7)->toDateString(), 'estado' => 'abierta', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

function dpOfertar(int $solicitudId): object
{
    return app(Negociar::class)->ofertar(DP_TITULAR, $solicitudId, ['uuid_cliente' => (string) Str::uuid(), 'tipo' => 'acepta_propuesta'])[0];
}

function dpDronDelEquipo(int $equipoId): ?int
{
    return app(LecturaIntegrantesDeEquipo::class)->integrantes($equipoId)?->dronId;
}

it('el primer dron aprobado es el principal, y registrar o aprobar otro no lo cambia', function () {
    $primero = dpDron('T40', aprobado: false);
    expect(dpPrincipales())->toBe([]);

    dpResolver($primero, AccionAprobacion::Aprobar);
    expect(dpPrincipales())->toBe([$primero]);

    $segundo = dpDron('T50', aprobado: false);
    expect(dpPrincipales())->toBe([$primero])
        ->and(DB::table('prv_operadores')->where('id', 5)->value('estado'))->toBe('aprobado');

    dpResolver($segundo, AccionAprobacion::Aprobar);
    expect(dpPrincipales())->toBe([$primero]);
});

it('el titular cambia el principal, repetirlo no cambia nada y siempre hay uno solo', function () {
    $a = dpDron('T40');
    $b = dpDron('T50');

    dpMarcar($b)->assertOk()->assertJsonPath('dron.id', $b)->assertJsonPath('dron.principal', true);
    expect(dpPrincipales())->toBe([$b]);

    $antes = DB::table('flo_equipos')->count();
    dpMarcar($b)->assertOk();
    expect(DB::table('flo_equipos')->count())->toBe($antes);

    // Ir y volver, el mismo día y otro día.
    dpMarcar($a)->assertOk();
    Carbon::setTestNow(now()->addDays(3));
    dpMarcar($b)->assertOk();
    dpMarcar($a)->assertOk();
    expect(dpPrincipales())->toBe([$a])
        ->and(DB::table('flo_equipos')->where('operador_id', 5)->whereNull('vigente_hasta')->whereNull('deleted_at')->count())->toBe(1);

    // Aprobar uno nuevo respeta la elección.
    dpDron('T60');
    expect(dpPrincipales())->toBe([$a]);
});

it('un dron que no está aprobado no puede ser el principal', function (string $estado) {
    $a = dpDron('T40');
    $b = dpDron('T50');
    DB::table('flo_drones')->where('id', $b)->update(['estado' => $estado]);

    dpMarcar($b)->assertStatus(409)->assertJsonPath('codigo', 'dron_no_aprobado');
    expect(dpPrincipales())->toBe([$a]);
})->with(['pendiente', 'rechazado', 'suspendido', 'baja']);

it('un dron ajeno o inexistente responde 404, y sin token 401', function () {
    dpDron('T40');
    $ajeno = dpDron('T50', titular: DP_OTRO_TITULAR);

    $this->putJson("/api/proveedores/drones/{$ajeno}/principal")->assertUnauthorized();
    dpMarcar($ajeno)->assertNotFound();
    dpMarcar(987654)->assertNotFound();
    expect(DB::table('flo_equipos')->where('dron_id', $ajeno)->value('operador_id'))->toEqual(10);
});

it('no le quita el dron a otro operador de la empresa, y deja todo como estaba', function () {
    $a = dpDron('T40');
    $b = dpDron('T50');
    dpOperador(6, 1, DP_EMPLEADO);
    DB::table('flo_equipos')->insert(['proveedor_id' => 1, 'operador_id' => 6, 'dron_id' => $b, 'vigente_desde' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

    dpMarcar($b)->assertStatus(409)->assertJsonPath('codigo', 'dron_en_otro_equipo');
    expect(dpPrincipales())->toBe([$a]);

    // En el panel, cada operador ve el suyo.
    $principal = fn (int $operador): array => array_column(array_filter(app(FlotaDeLaCuenta::class)->dronesDe(1, $operador), fn ($dron): bool => $dron->principal), 'id');
    expect($principal(5))->toBe([$a])->and($principal(6))->toBe([$b]);
});

it('con la cuenta suspendida no se cambia', function () {
    dpDron('T40');
    $b = dpDron('T50');
    DB::table('prv_operadores')->where('id', 5)->update(['estado' => 'suspendido']);

    dpMarcar($b)->assertStatus(409)->assertJsonPath('codigo', 'operador_no_disponible');
});

it('si el principal deja de estar aprobado, pasa a otro y el operador sigue ofertando', function () {
    $a = dpDron('T40');
    $b = dpDron('T50');

    dpResolver($a, AccionAprobacion::Suspender);
    expect(dpPrincipales())->toBe([$b])
        ->and(app(LecturaEquipos::class)->tieneEquipoApto(1))->toBeTrue();
    $aviso = DB::table('ntf_notificaciones')->where('tipo', 'dron_principal_cambiado')->sole();
    expect((int) $aviso->usuario_id)->toBe(DP_TITULAR)
        ->and((int) $aviso->recurso_id)->toBe($b)
        ->and(json_decode((string) $aviso->parametros, true))->toEqual(['nuevo' => 'DJI T50', 'anterior' => 'DJI T40']);

    // Rehabilitarlo no le quita el lugar al que lo reemplazó.
    dpResolver($a, AccionAprobacion::Rehabilitar);
    expect(dpPrincipales())->toBe([$b]);
});

it('sin otro dron aprobado queda sin principal, y lo recupera al rehabilitarlo', function () {
    $a = dpDron('T40');
    dpDron('T50', aprobado: false);

    dpResolver($a, AccionAprobacion::Suspender);
    expect(dpPrincipales())->toBe([])
        ->and(DB::table('ntf_notificaciones')->where('tipo', 'dron_principal_cambiado')->exists())->toBeFalse();

    dpResolver($a, AccionAprobacion::Rehabilitar);
    expect(dpPrincipales())->toBe([$a]);
});

it('la oferta vigente conserva su dron y se puede aceptar después de cambiar el principal; la nueva sale con el elegido', function () {
    $a = dpDron('T40');
    $b = dpDron('T50');
    $oferta = dpOfertar(dpSolicitud(1));

    dpMarcar($b)->assertOk();

    expect($oferta->fresh()->estado->value)->toBe('vigente')
        ->and(dpDronDelEquipo($oferta->equipo_id))->toBe($a)
        ->and(dpDronDelEquipo(dpOfertar(dpSolicitud(2))->equipo_id))->toBe($b);

    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, DP_CLIENTE, $oferta->id);
    expect(DB::table('sol_solicitudes_servicio')->where('id', 1)->value('equipo_id'))->toEqual($oferta->equipo_id);
});

it('cambiar de dron no permite dos trabajos a la vez', function () {
    dpDron('T40');
    $b = dpDron('T50');
    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, DP_CLIENTE, dpOfertar(dpSolicitud(1))->id);

    dpMarcar($b)->assertOk();

    expect(fn () => dpOfertar(dpSolicitud(2)))->toThrow(fn (NegociacionInvalida $e) => expect($e->codigo)->toBe('operador_con_trabajo'));
});

function dpOfertarPorApi(int $solicitudId, ?int $dronId): TestResponse
{
    return dpApi()->postJson("/api/solicitudes/{$solicitudId}/ofertas", ['uuid_cliente' => (string) Str::uuid(), 'tipo' => 'acepta_propuesta', ...($dronId === null ? [] : ['dron_id' => $dronId])]);
}

it('al ofertar se elige un dron propio aprobado, que pasa a ser el principal; sin elegir va el principal', function () {
    $a = dpDron('T40');
    $b = dpDron('T50');

    $primera = dpOfertarPorApi(dpSolicitud(1), null)->assertCreated()->assertJsonPath('oferta.no_disponible', false)->json('oferta');
    expect(dpDronDelEquipo($primera['equipo_id']))->toBe($a);

    $segunda = dpOfertarPorApi(dpSolicitud(2), $b)->assertCreated()->json('oferta');
    expect(dpDronDelEquipo($segunda['equipo_id']))->toBe($b)
        ->and(dpPrincipales())->toBe([$b])
        ->and(dpDronDelEquipo($primera['equipo_id']))->toBe($a);
});

it('no se oferta con un dron ajeno o sin aprobar, y el principal no cambia', function () {
    $a = dpDron('T40');
    $pendiente = dpDron('T50', aprobado: false);
    $ajeno = dpDron('T60', titular: DP_OTRO_TITULAR);
    dpSolicitud(1);

    dpOfertarPorApi(1, $ajeno)->assertNotFound();
    dpOfertarPorApi(1, $pendiente)->assertStatus(409)->assertJsonPath('codigo', 'dron_no_aprobado');

    expect(dpPrincipales())->toBe([$a])
        ->and(DB::table('neg_ofertas')->count())->toBe(0);
});

it('el perfil del operador dice su trabajo en marcha', function () {
    dpDron('T40');
    dpApi()->getJson('/api/proveedores/mi')->assertOk()->assertJsonPath('trabajo_en_marcha', null);

    app(Negociar::class)->aceptar(Negociar::LADO_CLIENTE, DP_CLIENTE, dpOfertar(dpSolicitud(1))->id);

    dpApi()->getJson('/api/proveedores/mi')->assertOk()
        ->assertJsonPath('trabajo_en_marcha.solicitud_id', 1)
        ->assertJsonPath('trabajo_en_marcha.inicio', now()->addDays(5)->toDateString())
        ->assertJsonPath('trabajo_en_marcha.puede_ofertar_hasta', now()->addDay()->toDateString());
});

it('un equipo cerrado sin reemplazo, o con su dron suspendido, no cumple la oferta', function () {
    $a = dpDron('T40');
    $equipo = (int) DB::table('flo_equipos')->where('dron_id', $a)->value('id');
    $b = dpDron('T50');
    dpMarcar($b)->assertOk();
    $disponible = fn () => app(EquiposDeOfertas::class)->disponible(1, $equipo);
    expect($disponible()?->dronId)->toBe($a);

    DB::table('flo_drones')->where('id', $a)->update(['estado' => 'suspendido']);
    expect($disponible())->toBeNull();

    DB::table('flo_drones')->where('id', $a)->update(['estado' => 'aprobado']);
    DB::table('flo_equipos')->where('dron_id', $b)->update(['deleted_at' => now()]);
    expect($disponible())->toBeNull();
});

it('un operador que no es titular sigue viendo su trabajo cuando su equipo se cierra o se reemplaza', function (array $cierre) {
    dpOperador(6, 1, DP_EMPLEADO);
    $dron = dpDron('T40');
    $equipo = DB::table('flo_equipos')->insertGetId(['proveedor_id' => 1, 'operador_id' => 6, 'dron_id' => $dron, 'vigente_desde' => now()->subDays(10)->toDateString(), 'created_at' => now(), 'updated_at' => now(), ...$cierre]);
    dpSolicitud(1);
    DB::table('sol_solicitudes_servicio')->where('id', 1)->update(['estado' => 'en_ejecucion', 'proveedor_id' => 1, 'equipo_id' => $equipo]);

    expect(app(ListarServiciosDelProveedor::class)->ejecutar(DP_EMPLEADO))->toHaveCount(1)
        ->and(app(VerServicioDelProveedor::class)->ejecutar(DP_EMPLEADO, 1)?->id)->toBe(1)
        // Sigue sin alcanzar lo de una cuenta que nunca estuvo en ese equipo.
        ->and(app(VerServicioDelProveedor::class)->ejecutar(DP_OTRO_TITULAR, 1))->toBeNull();
})->with([
    'cerrado ayer' => [fn () => ['vigente_hasta' => now()->subDay()->toDateString()]],
    'retirado el mismo día' => [fn () => ['deleted_at' => now()]],
]);
