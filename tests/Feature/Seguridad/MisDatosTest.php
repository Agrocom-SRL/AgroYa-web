<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * «Mis datos» (`GET /api/cuenta/mis-datos`): lo que la cuenta con sesión declaró al registrarse y el estado de su ficha, contra el
 * esquema y las rutas reales. Solo datos propios; nunca selfie, imágenes de documentos, token ni datos de otras personas.
 */

const UUID_MIS_DATOS = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    RateLimiter::clear('registro-publico');
    Cache::flush();
    Event::fake([ProveedorRegistrado::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_sec_eliminaciones_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table',
        'create_flo_drones_table',
        'agrega_verificacion_de_cliente',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['prv_documentos', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_eliminaciones', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** @param  array<string, mixed>  $extra */
function registrarParaMisDatos(string $ruta, string $usuario, string $telefono, string $documento, array $extra = []): void
{
    $propios = $ruta === '/api/clientes/registro'
        ? ['tipo' => 'persona', 'documento_tipo' => 'ci', 'documento_numero' => $documento]
        : ['tipo' => 'independiente', 'razon_social' => "Drones {$usuario}", 'documento_fiscal' => (string) (1000000 + abs(crc32($usuario)) % 8000000), 'documento_identidad' => $documento];

    test()->postJson($ruta, [
        ...Autorregistro::campos("{$usuario}@correo.test"),
        ...$propios,
        'nombre' => 'Rosa Condori Vargas', 'username' => $usuario, 'password' => 'Clave1234', 'telefono' => $telefono,
        'nombres' => 'Rosa', 'apellidos' => 'Condori Vargas', 'fecha_nacimiento' => '1985-03-02',
        ...$extra,
    ])->assertCreated();
}

function entrarParaMisDatos(string $usuario, string $app): string
{
    // El titular independiente lleva dos roles de app (transitorio): se elige el de su app.
    $rol = (int) DB::table('sec_roles')->where('name', $app)->value('id');
    $respuesta = test()->postJson('/api/auth/token', ['username' => $usuario, 'password' => 'Clave1234', 'uuid_dispositivo' => UUID_MIS_DATOS, 'app' => $app, 'role_id' => $rol]);
    $respuesta->assertCreated();

    return (string) $respuesta->json('token');
}

it('rechaza sin token con 401', function () {
    $this->getJson('/api/cuenta/mis-datos')->assertStatus(401);
});

it('el cliente ve sus propios datos aunque su cuenta no esté aprobada', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.cliente', '+59170000001', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.cliente', 'cliente');

    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos['tipo_cuenta'])->toBe('cliente')
        ->and($datos['username'])->toBe('rosa.cliente')
        ->and($datos['nombres'])->toBe('Rosa')
        ->and($datos['apellidos'])->toBe('Condori Vargas')
        ->and($datos['documento_identidad'])->toBe(['tipo' => 'ci', 'numero' => '7845123SC'])
        ->and($datos['telefono'])->toBe('+59170000001')
        ->and($datos['correo_respaldo'])->toBe('rosa.cliente@correo.test')
        ->and($datos['registrado_en'])->not->toBeNull()
        ->and($datos['aprobacion'])->toBe(['estado' => 'pendiente', 'motivo' => null, 'aprobado_en' => null])
        ->and($datos['verificacion']['documentos_faltantes'])->toBe(['selfie', 'documento_identidad'])
        ->and($datos['cliente']['tipo'])->toBe('persona')
        ->and($datos['proveedor'])->toBeNull();
});

it('el proveedor ve sus propios datos y no los de otra cuenta', function () {
    registrarParaMisDatos('/api/proveedores/registro', 'rosa.pro', '+59170000002', '7845123 SC');
    registrarParaMisDatos('/api/clientes/registro', 'otro.cliente', '+59170000003', '1234567', ['nombres' => 'Otro', 'apellidos' => 'Distinto', 'nombre' => 'Otro Distinto', 'fecha_nacimiento' => '1990-07-09']);
    $sesion = entrarParaMisDatos('rosa.pro', 'proveedor');

    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos['tipo_cuenta'])->toBe('proveedor')
        ->and($datos['nombres'])->toBe('Rosa')
        ->and($datos['documento_identidad']['numero'])->toBe('7845123SC')
        ->and($datos['telefono'])->toBe('+59170000002')
        ->and($datos['aprobacion']['estado'])->toBe('pendiente')
        ->and($datos['proveedor']['rol'])->toBe('titular')
        ->and($datos['proveedor']['razon_social'])->toBe('Drones rosa.pro')
        ->and($datos['proveedor']['documento_fiscal'])->not->toBeNull()
        ->and($datos['cliente'])->toBeNull()
        ->and(json_encode($datos))->not->toContain('Distinto')->not->toContain('1234567');
});

it('no entrega selfie, imágenes de documentos ni token', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.cliente', '+59170000001', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.cliente', 'cliente');

    $cuerpo = json_encode($this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json());

    foreach (['selfie_url', 'foto_url', 'archivo', 'ruta', 'imagen', 'token', 'password'] as $clave) {
        expect($cuerpo)->not->toContain("\"{$clave}\"");
    }
});

it('un operador de empresa ve sus datos personales y su empresa, no los de otros operadores ni su documento fiscal', function () {
    registrarParaMisDatos('/api/proveedores/registro', 'empresa.titular', '+59170000010', '1111111', ['tipo' => 'tercero', 'razon_social' => 'Fumigaciones SRL', 'nombres' => 'Titular', 'apellidos' => 'Empresa', 'nombre' => 'Titular Empresa']);
    registrarParaMisDatos('/api/proveedores/registro', 'operador.uno', '+59170000011', '2222222', ['nombres' => 'Uno', 'apellidos' => 'Piloto', 'nombre' => 'Uno Piloto']);
    registrarParaMisDatos('/api/proveedores/registro', 'operador.dos', '+59170000012', '3333333', ['nombres' => 'Dos', 'apellidos' => 'Ayudante', 'nombre' => 'Dos Ayudante']);

    $empresa = (int) DB::table('prv_proveedores')->where('razon_social', 'Fumigaciones SRL')->value('id');
    foreach (['operador.uno', 'operador.dos'] as $usuario) {
        $id = (int) DB::table('sec_usuarios')->where('username', $usuario)->value('id');
        DB::table('prv_operadores')->where('usuario_id', $id)->delete();
        DB::table('prv_proveedores')->where('usuario_titular_id', $id)->delete();
        DB::table('prv_operadores')->insert(['proveedor_id' => $empresa, 'usuario_id' => $id, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now()]);
    }
    $sesion = entrarParaMisDatos('operador.uno', 'proveedor');

    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos['nombres'])->toBe('Uno')
        ->and($datos['apellidos'])->toBe('Piloto')
        ->and($datos['documento_identidad']['numero'])->toBe('2222222')
        ->and($datos['proveedor']['rol'])->toBe('operador')
        ->and($datos['proveedor']['razon_social'])->toBe('Fumigaciones SRL')
        ->and($datos['proveedor']['documento_fiscal'])->toBeNull()
        ->and($datos['aprobacion']['estado'])->toBe('pendiente')
        ->and(json_encode($datos))->not->toContain('Ayudante')->not->toContain('3333333')->not->toContain('Titular')->not->toContain('1111111');
});
