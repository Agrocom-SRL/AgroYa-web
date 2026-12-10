<?php

use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Aplicacion\VerServicioDelProveedor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;

/*
 * `GET /api/proveedores/mi/servicios/{id}` (`verMiServicio`): el alcance sale del token y un servicio ajeno
 * es indistinguible de uno inexistente (404, invariante 5 de CLAUDE.md). Contra el esquema real (SQLite en memoria).
 */

beforeEach(function () {
    RateLimiter::clear('login-campo');
    Cache::flush();

    Esquema::migrar([
        'create_sec_aceptaciones_table',
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        ...Esquema::PROPUESTAS,
        'create_flo_drones_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_flo_equipos_table',
        'create_sol_cliente_contactos_table',
        'create_cal_calificaciones_table',
    ]);

    foreach (['sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_usuarios', 'sol_solicitudes_servicio', 'sol_terrenos', 'cal_calificaciones'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }

    // La puerta del endpoint: el permiso lo traen los roles de proveedor y de operador, no el de cliente.
    $permisoId = DB::table('sec_permisos')->insertGetId(['code' => 'negociacion.oferta.proveedor', 'description' => 'Ofertar como proveedor', 'state' => true, 'ambito' => 'app', 'created_at' => $ahora, 'updated_at' => $ahora]);

    foreach (['proveedor', 'operador'] as $rol) {
        DB::table('sec_rol_permisos')->insert(['rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'permiso_id' => $permisoId, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
});

/** Una cuenta de app con su rol y un token de dispositivo real (login por la API). */
function tokenDeCuentaAjena(string $username, string $tipoCuenta, string $rol, string $app): string
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => $tipoCuenta, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora]);

    return test()->postJson('/api/auth/token', [
        'username' => $username, 'password' => 'Clave1234', 'uuid_dispositivo' => (string) Str::uuid(), 'app' => $app,
    ])->assertCreated()->json('token');
}

/** @param array<string, mixed> $extra */
function servicioAjenoSolicitud(string $estado, ?int $equipoId, ?int $proveedorId, array $extra = []): int
{
    DB::table('sol_clientes')->insertOrIgnore(['id' => 1, 'usuario_id' => 55, 'tipo' => 'persona', 'razon_social' => 'Cliente Ana', 'telefono' => '70011122', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    $terreno = DB::table('sol_terrenos')->insertGetId(['cliente_id' => 1, 'nombre' => 'Lote Norte', 'hectareas' => '120.5000', 'cultivo' => 'Soya', 'acceso_dificil' => false, 'created_at' => now(), 'updated_at' => now()]);

    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => 1, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80.0000', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'urgente' => false,
        'estado' => $estado, 'equipo_id' => $equipoId, 'proveedor_id' => $proveedorId, 'created_at' => now(), 'updated_at' => now(), ...$extra,
    ]);
}

/** El caso de uso con la cuenta acotada: titular de `$proveedorId` (o ninguno) y operador de `$equipos`. */
function verMiServicioComo(int $solicitudId, ?int $proveedorId, array $equipos): ?array
{
    test()->mock(LecturaProveedores::class)
        ->shouldReceive('proveedorDelTitular')
        ->andReturn($proveedorId === null ? null : new DatosProveedor($proveedorId, 9, 'tercero', 'Fumigaciones Sur', 'aprobado'));
    test()->mock(LecturaEquipos::class)->shouldReceive('equiposDeCuenta')->andReturn($equipos);

    return app(VerServicioDelProveedor::class)->ejecutar(9, $solicitudId)?->toArray();
}

it('rechaza sin token el servicio del proveedor', function () {
    test()->getJson('/api/proveedores/mi/servicios/1')->assertStatus(401);
});

it('una cuenta de cliente no lee servicios del proveedor: 403', function () {
    $token = tokenDeCuentaAjena('beto.cliente', 'cliente', 'cliente', 'cliente');

    test()->withToken($token)->getJson('/api/proveedores/mi/servicios/1')->assertForbidden();
});

it('un proveedor sin servicios recibe 404 por un id inexistente, igual que por uno ajeno', function () {
    $ajeno = servicioAjenoSolicitud('adjudicada', 99, 5);
    $token = tokenDeCuentaAjena('carla.proveedor', 'proveedor', 'proveedor', 'operador');

    test()->withToken($token)->getJson("/api/proveedores/mi/servicios/{$ajeno}")->assertNotFound();
    test()->withToken($token)->getJson('/api/proveedores/mi/servicios/987654')->assertNotFound();
});

it('el proveedor A no ve el servicio del proveedor B', function () {
    $deB = servicioAjenoSolicitud('adjudicada', 99, 4);

    expect(verMiServicioComo($deB, 3, [7]))->toBeNull();
});

it('un operador sin vínculo al equipo del servicio no lo ve', function () {
    $delEquipo = servicioAjenoSolicitud('en_ejecucion', 7, 4);

    expect(verMiServicioComo($delEquipo, null, []))->toBeNull()
        ->and(verMiServicioComo($delEquipo, null, [8]))->toBeNull();
});

it('una solicitud que aún no es servicio no se lee por id: 404 en abierta y en cancelada sin rescisión', function (string $estado) {
    $id = servicioAjenoSolicitud($estado, 7, 3);

    expect(verMiServicioComo($id, 3, [7]))->toBeNull();
})->with(['abierta', 'con_ofertas', 'cancelada']);

it('el titular y el operador del equipo leen el servicio tras adjudicar, finalizar, calificar y rescindir', function (string $estado, array $extra) {
    $id = servicioAjenoSolicitud($estado, 7, 3, $extra);

    $comoTitular = verMiServicioComo($id, 3, []);
    $comoOperador = verMiServicioComo($id, null, [7]);

    expect($comoTitular['id'])->toBe($id)
        ->and($comoTitular['estado'])->toBe($estado)
        ->and($comoOperador)->toBe($comoTitular);
})->with([
    'adjudicada' => ['adjudicada', []],
    'en ejecución' => ['en_ejecucion', []],
    'finalizada' => ['finalizada', ['monto_final' => '9440.00', 'finalizada_en' => '2026-12-01 10:00:00']],
    'calificada' => ['calificada', ['monto_final' => '9440.00', 'finalizada_en' => '2026-12-01 10:00:00']],
    'rescindida' => ['cancelada', ['rescindida_por' => 'cliente', 'motivo_rescision' => 'No se presentó el equipo', 'rescindida_en' => '2026-12-01 15:30:00']],
]);
