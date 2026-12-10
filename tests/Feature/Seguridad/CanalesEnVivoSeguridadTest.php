<?php

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Esquema;
use Tests\Soporte\Ubicaciones;

/*
 * `POST /api/broadcasting/auth` firma la suscripción a un canal privado del socket solo a quien
 * `AutorizarCanalEnVivo` deja entrar. Con tokens de dispositivo reales, rutas reales y el broadcaster
 * `reverb` con clave y secreto de prueba. Un canal ajeno y uno inexistente responden idéntico.
 */

beforeEach(function () {
    // Clave y secreto generados en cada prueba: ningún valor con forma de secreto vive en el repo.
    $this->claveDelSocket = 'k'.bin2hex(random_bytes(12));

    RateLimiter::clear('login-campo');
    Cache::flush();

    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => $this->claveDelSocket,
        'broadcasting.connections.reverb.secret' => bin2hex(random_bytes(12)),
        'broadcasting.connections.reverb.app_id' => 'agroya-prueba',
    ]);
    // Los canales se registran en el broadcaster por defecto al arrancar: se vuelven a registrar en el de la prueba.
    Broadcast::purge('reverb');
    Broadcast::purge('null');
    require base_path('routes/channels.php');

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
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_neg_ofertas_table',
        ...Esquema::PENALIZACIONES,
    ]);
    Ubicaciones::sembrar();

    foreach (['sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_roles', 'sec_usuarios', 'prv_operadores', 'prv_proveedores', 'neg_ofertas', 'sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    foreach (['cliente', 'proveedor'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    }
});

/** @return array{0: int, 1: string} id de la cuenta y su token de dispositivo */
function cuentaConToken(string $username, string $tipo): array
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => $tipo, 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert([
        'usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $tipo)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    $token = test()->postJson('/api/auth/token', [
        'username' => $username, 'password' => 'Clave1234', 'uuid_dispositivo' => '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31', 'app' => $tipo,
    ])->assertCreated()->json('token');

    return [$id, $token];
}

function solicitudDelCliente(int $usuarioId): int
{
    $cliente = DB::table('sol_clientes')->insertGetId([
        'usuario_id' => $usuarioId, 'tipo' => 'persona', 'razon_social' => "Cliente {$usuarioId}", 'telefono' => '70012345',
        'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $terreno = DB::table('sol_terrenos')->insertGetId([
        'cliente_id' => $cliente, 'nombre' => 'Lote', 'hectareas' => '100.0000', 'cultivo' => 'Soya', 'acceso_dificil' => false,
        'departamento_codigo' => Ubicaciones::DEPARTAMENTO, 'provincia_codigo' => Ubicaciones::PROVINCIA, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $cliente, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80.0000', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'estado' => 'abierta',
        'precio_ha_propuesto' => '125.0000', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function pedirFirma(?string $token, string $canal): TestResponse
{
    return test()->withHeaders($token === null ? [] : ['Authorization' => "Bearer {$token}"])
        ->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $canal]);
}

it('rechaza sin token la firma de un canal', function () {
    pedirFirma(null, 'private-usuario.1')->assertStatus(401);
});

it('firma al dueño de la solicitud y a la propia cuenta', function () {
    [$cliente, $token] = cuentaConToken('ana.cliente', 'cliente');
    $solicitud = solicitudDelCliente($cliente);

    foreach (["private-solicitud.{$solicitud}", "private-usuario.{$cliente}"] as $canal) {
        $respuesta = pedirFirma($token, $canal)->assertOk();

        expect($respuesta->json('auth'))->toStartWith($this->claveDelSocket.':');
    }
});

it('responde el mismo 403, sin firma, para un canal ajeno, inexistente o de otro tipo', function () {
    [$duenio] = cuentaConToken('ana.cliente', 'cliente');
    $solicitud = solicitudDelCliente($duenio);
    [$otro, $token] = cuentaConToken('beto.cliente', 'cliente');
    [, $tokenProveedor] = cuentaConToken('carla.proveedor', 'proveedor');

    $inexistente = 99999;
    $tipoDesconocido = 'desconocido';

    $respuestas = [
        pedirFirma($token, "private-solicitud.{$solicitud}"),
        pedirFirma($token, "private-solicitud.{$inexistente}"),
        pedirFirma($token, "private-usuario.{$duenio}"),
        pedirFirma($token, "private-conversacion.{$solicitud}.1"),
        pedirFirma($token, "private-conversacion.{$inexistente}.1"),
        pedirFirma($token, "private-{$tipoDesconocido}.1"),
        pedirFirma($tokenProveedor, "private-solicitud.{$solicitud}"),
        pedirFirma($tokenProveedor, "private-conversacion.{$solicitud}.1"),
    ];

    expect($otro)->not->toBe($duenio);
    foreach ($respuestas as $respuesta) {
        $respuesta->assertStatus(403);
        expect($respuesta->json('auth'))->toBeNull()
            ->and($respuesta->getContent())->toBe($respuestas[0]->getContent());
    }
});

it('valida el cuerpo y no firma un canal sin nombre', function () {
    [, $token] = cuentaConToken('ana.cliente', 'cliente');

    test()->withHeaders(['Authorization' => "Bearer {$token}"])->postJson('/api/broadcasting/auth', [])->assertStatus(422);
});

it('responde 503 tiempo_real_no_disponible, no 200 vacío, si la difusión no es reverb', function () {
    [$cliente, $token] = cuentaConToken('ana.cliente', 'cliente');
    config(['broadcasting.default' => 'null']);

    foreach (['log', 'null'] as $driver) {
        config(['broadcasting.default' => $driver]);
        pedirFirma($token, "private-usuario.{$cliente}")->assertStatus(503)->assertJson(['codigo' => 'tiempo_real_no_disponible']);
    }
});
