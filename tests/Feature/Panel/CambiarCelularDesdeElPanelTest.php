<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * La oficina carga o corrige el celular de un cliente, un proveedor o un operador desde su ficha (ADR 0086, enmienda
 * del 2026-12-16): E.164, único por tipo de cuenta, queda sin verificar, se cierran las sesiones abiertas y la persona
 * entra después por `POST /api/sesion/por-celular` con el número nuevo. La autorización del panel se reemplaza por una
 * que concede los permisos de la prueba.
 */

const CCP_OFICINA = 901;

/** @var list<string> permisos que concede la autorización de la prueba */
function ccpPermisos(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    RateLimiter::for('sesion-por-celular', fn () => Limit::none());
    Cache::flush();
    config(['verificacion.celular.activo' => true]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'create_sec_personas_table',
        'create_sec_usuario_preferencias_table',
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
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_versiones_a_prv_documentos',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
        'agrega_correo_a_sec_verificaciones_telefono',
        'agrega_correo_verificado_en_a_sec_usuarios',
        'agrega_datos_editados_en_a_sec_usuarios',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['plt_bitacoras', 'sec_eliminaciones', 'sec_tokens_dispositivo', 'ntf_dispositivos', 'flo_drones', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles', 'sec_verificaciones_telefono'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    Event::fake([ProveedorRegistrado::class]);

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, ccpPermisos(), true);
        }

        public function cascara(Request $request): array
        {
            return [];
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

    ccpPermisos([
        'solicitudes.cliente.crear', 'proveedores.proveedor.crear', 'proveedores.operador.crear',
        'solicitudes.cliente.cambiar_celular', 'proveedores.proveedor.cambiar_celular', 'proveedores.operador.cambiar_celular',
    ]);

    // Sin CSRF ni las guardas de la sesión del panel, pero con el enlace de modelos de la ruta (`{cliente}`, `{operador}`).
    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class, ExigirCambioDeContrasena::class]);
    $this->actingAs((new SecUser)->forceFill(['id' => CCP_OFICINA, 'name' => 'Oficina']), 'interno');
});

/** Una verificación de correo ya confirmada para la app (ADR 0089): devuelve el token en claro. */
function ccpTokenDeVerificacion(string $correo, string $app): string
{
    $token = Str::random(40);
    SecVerificacionDeTelefono::query()->create([
        'uuid' => (string) Str::uuid(),
        'telefono' => null,
        'correo' => $correo,
        'app' => $app === 'operador' ? 'proveedor' : $app,
        'canal' => 'correo',
        'intentos' => 0,
        'codigo_hash' => str_repeat('a', 64),
        'vence_en' => now()->addMinutes(10),
        'verificada_en' => now(),
        'token_hash' => TokensDeVerificacionDeTelefono::hash($token),
        'token_vence_en' => now()->addMinutes(30),
    ]);

    return $token;
}

/**
 * Entra a la app de la cuenta que tiene ese celular con el código que llega a su correo (ADR 0089: el celular es solo
 * contacto). Si la cuenta aún no tiene correo, se le carga uno, como lo haría la oficina.
 */
function ccpEntrar(string $telefono, string $app): TestResponse
{
    app('auth')->forgetGuards();
    $cuenta = DB::table('sec_usuarios')->where('telefono', $telefono)->where('tipo_cuenta', $app === 'cliente' ? 'cliente' : 'proveedor')->first();
    $correo = $cuenta?->email;
    if ($cuenta !== null && $correo === null) {
        $correo = 'c'.ltrim($telefono, '+').'@example.com';
        DB::table('sec_usuarios')->where('id', $cuenta->id)->update(['email' => $correo]);
    }

    return test()->postJson('/api/sesion/por-celular', [
        'token_de_verificacion' => ccpTokenDeVerificacion((string) $correo, $app),
        'app' => $app,
        'uuid_dispositivo' => (string) Str::uuid(),
        'nombre_dispositivo' => 'Moto G84',
    ]);
}

function ccpCliente(string $telefono = '72288410'): int
{
    test()->post('/panel/cuentas/clientes', ['tipo' => 'persona', 'nombre' => 'Luis Antelo', 'email' => 'c'.$telefono.'@example.com', 'telefono' => $telefono])->assertRedirect();

    return (int) DB::table('sol_clientes')->orderByDesc('id')->value('id');
}

function ccpProveedor(string $tipo = 'tercero', string $telefono = '70011223', string $documento = '5566'): int
{
    test()->post('/panel/cuentas/proveedores', [
        'tipo' => $tipo, 'nombre' => 'Rodrigo Suárez', 'email' => 'p'.$telefono.'@example.com', 'telefono' => $telefono, 'razon_social' => 'Rodrigo Suárez '.$documento,
        'documento_fiscal' => $documento, 'nombres' => 'Rodrigo', 'apellidos' => 'Suárez', 'documento_identidad' => $documento.'1', 'mayor_de_edad' => '1',
    ])->assertRedirect();

    return (int) DB::table('prv_proveedores')->orderByDesc('id')->value('id');
}

function ccpOperador(int $proveedorId, string $telefono = '70099887'): int
{
    test()->post('/panel/cuentas/operadores', [
        'proveedor_id' => $proveedorId, 'nombre' => 'Carla Rojas', 'email' => 'o'.$telefono.'@example.com', 'telefono' => $telefono, 'licencia_numero' => 'L-2',
        'licencia_vence' => now()->addYear()->toDateString(), 'categoria_habilitacion' => 'A', 'mayor_de_edad' => '1',
    ])->assertRedirect();

    return (int) DB::table('prv_operadores')->orderByDesc('id')->value('id');
}

function ccpCuenta(string $tabla, int $id, string $columna = 'usuario_id'): object
{
    return DB::table('sec_usuarios')->where('id', DB::table($tabla)->where('id', $id)->value($columna))->first();
}

function ccpSesionesAbiertas(int $usuarioId): int
{
    return DB::table('sec_tokens_dispositivo')->where('usuario_id', $usuarioId)->whereNull('deleted_at')->count();
}

test('la oficina cambia el celular de un cliente: queda sin verificar, se cierran sus sesiones y sigue entrando con su correo', function () {
    $clienteId = ccpCliente();
    ccpEntrar('+59172288410', 'cliente')->assertOk();
    $cuenta = ccpCuenta('sol_clientes', $clienteId);
    expect($cuenta->correo_verificado_en)->not->toBeNull()->and(ccpSesionesAbiertas($cuenta->id))->toBe(1);

    app('auth')->forgetGuards();
    $this->actingAs((new SecUser)->forceFill(['id' => CCP_OFICINA, 'name' => 'Oficina']), 'interno');
    $this->post("/panel/cuentas/clientes/{$clienteId}/celular", ['telefono' => '+591 7333 4444'])
        ->assertRedirect("/panel/cuentas/clientes/{$clienteId}")
        ->assertSessionHas('estado', __('proveedores.celular.cambiado'));

    $cuenta = ccpCuenta('sol_clientes', $clienteId);
    expect($cuenta->telefono)->toBe('+59173334444')
        ->and($cuenta->telefono_verificado_en)->toBeNull()
        ->and(ccpSesionesAbiertas($cuenta->id))->toBe(0)
        ->and(DB::table('sol_clientes')->where('id', $clienteId)->value('telefono'))->toBe('+59173334444');

    // Bitácora: el cambio del teléfono de la cuenta, con quién lo hizo.
    $registro = DB::table('plt_bitacoras')->where('tabla', 'sec_usuarios')->where('registro_id', $cuenta->id)->where('accion', 'actualizado')->orderByDesc('id')->first();
    expect($registro)->not->toBeNull()
        ->and((int) $registro->usuario_id)->toBe(CCP_OFICINA)
        ->and(json_decode($registro->antes, true)['telefono'])->toBe('+59172288410')
        ->and(json_decode($registro->despues, true)['telefono'])->toBe('+59173334444');

    ccpEntrar('+59173334444', 'cliente')->assertOk();
    expect(ccpCuenta('sol_clientes', $clienteId)->telefono_verificado_en)->toBeNull();
});

test('la oficina cambia el celular del titular de un proveedor', function () {
    $proveedorId = ccpProveedor();

    $this->post("/panel/cuentas/proveedores/{$proveedorId}/celular", ['telefono' => '73334445'])->assertRedirect("/panel/cuentas/proveedores/{$proveedorId}");

    $cuenta = ccpCuenta('prv_proveedores', $proveedorId, 'usuario_titular_id');
    expect($cuenta->telefono)->toBe('+59173334445')
        ->and($cuenta->telefono_verificado_en)->toBeNull()
        ->and(DB::table('prv_proveedores')->where('id', $proveedorId)->value('telefono'))->toBe('+59173334445');

    ccpEntrar('+59173334445', 'proveedor')->assertOk();
});

test('la oficina cambia el celular de un operador y cierra sus sesiones', function () {
    $operadorId = ccpOperador(ccpProveedor());
    ccpEntrar('+59170099887', 'operador')->assertOk();
    $cuenta = ccpCuenta('prv_operadores', $operadorId);
    expect(ccpSesionesAbiertas($cuenta->id))->toBe(1);

    app('auth')->forgetGuards();
    $this->actingAs((new SecUser)->forceFill(['id' => CCP_OFICINA, 'name' => 'Oficina']), 'interno');
    $this->post("/panel/cuentas/operadores/{$operadorId}/celular", ['telefono' => '73334446'])->assertRedirect("/panel/cuentas/operadores/{$operadorId}");

    $cuenta = ccpCuenta('prv_operadores', $operadorId);
    expect($cuenta->telefono)->toBe('+59173334446')
        ->and($cuenta->telefono_verificado_en)->toBeNull()
        ->and(ccpSesionesAbiertas($cuenta->id))->toBe(0);

    ccpEntrar('+59173334446', 'operador')->assertOk()->assertJsonPath('rol.name', 'operador');
});

test('un celular que no es válido no se guarda', function () {
    $clienteId = ccpCliente();

    $this->postJson("/panel/cuentas/clientes/{$clienteId}/celular", ['telefono' => '12'])->assertJsonValidationErrors('telefono');
    $this->postJson("/panel/cuentas/clientes/{$clienteId}/celular", [])->assertJsonValidationErrors('telefono');

    expect(ccpCuenta('sol_clientes', $clienteId)->telefono)->toBe('+59172288410');
});

test('un celular que ya tiene otra cuenta del mismo tipo vuelve a la ficha con el aviso de la oficina', function () {
    $primero = ccpCliente('72288410');
    $segundo = ccpCliente('72288411');

    $this->post("/panel/cuentas/clientes/{$segundo}/celular", ['telefono' => '+591 72288410'])
        ->assertRedirect("/panel/cuentas/clientes/{$segundo}")
        ->assertSessionHasErrors(['telefono' => __('proveedores.celular.ya_registrado_cliente')]);
    expect(ccpCuenta('sol_clientes', $segundo)->telefono)->toBe('+59172288411');

    $tercero = ccpProveedor('tercero', '70011223', '5566');
    $operadorId = ccpOperador($tercero, '70099887');
    $this->post("/panel/cuentas/operadores/{$operadorId}/celular", ['telefono' => '70011223'])
        ->assertSessionHasErrors(['telefono' => __('proveedores.celular.ya_registrado_proveedor')]);

    // El mismo número sirve a una cuenta de cliente y a una de proveedor.
    $this->post("/panel/cuentas/proveedores/{$tercero}/celular", ['telefono' => '72288410'])->assertSessionHasNoErrors();
    expect(ccpCuenta('sol_clientes', $primero)->telefono)->toBe('+59172288410');
});

test('el mismo celular que ya tiene la cuenta no cambia nada ni cierra sesiones', function () {
    $clienteId = ccpCliente();
    ccpEntrar('+59172288410', 'cliente')->assertOk();

    app('auth')->forgetGuards();
    $this->actingAs((new SecUser)->forceFill(['id' => CCP_OFICINA, 'name' => 'Oficina']), 'interno');
    $this->post("/panel/cuentas/clientes/{$clienteId}/celular", ['telefono' => '72288410'])
        ->assertSessionHas('estado', __('proveedores.celular.sin_cambios'));

    $cuenta = ccpCuenta('sol_clientes', $clienteId);
    expect($cuenta->telefono)->toBe('+59172288410')->and(ccpSesionesAbiertas($cuenta->id))->toBe(1);
});

test('sin el permiso de cambiar el celular responde 403', function () {
    $clienteId = ccpCliente();
    $operadorId = ccpOperador($proveedorId = ccpProveedor());
    ccpPermisos([]);

    $this->post("/panel/cuentas/clientes/{$clienteId}/celular", ['telefono' => '73334444'])->assertForbidden();
    $this->post("/panel/cuentas/proveedores/{$proveedorId}/celular", ['telefono' => '73334445'])->assertForbidden();
    $this->post("/panel/cuentas/operadores/{$operadorId}/celular", ['telefono' => '73334446'])->assertForbidden();

    expect(DB::table('sec_usuarios')->where('telefono', 'like', '+5917333444%')->count())->toBe(0);
});

test('el alta de un operador con un celular repetido muestra el aviso de la oficina', function () {
    $tercero = ccpProveedor('tercero', '70011223', '5566');

    $this->from('/panel/cuentas/operadores/crear')->post('/panel/cuentas/operadores', [
        'proveedor_id' => $tercero, 'nombre' => 'Carla Rojas', 'email' => 'carla@example.com', 'telefono' => '70011223', 'licencia_numero' => 'L-2',
        'licencia_vence' => now()->addYear()->toDateString(), 'categoria_habilitacion' => 'A', 'mayor_de_edad' => '1',
    ])->assertRedirect('/panel/cuentas/operadores/crear')
        ->assertSessionHasErrors(['estado' => __('proveedores.alta_manual.ya_registrado')]);
});

test('el administrador recibe los permisos de cambiar el celular', function () {
    $permisos = (new ReflectionClassConstant(SeguridadSeeder::class, 'PERMISOS'))->getValue();
    $deApp = array_merge(...array_values((array) config('permisos_app', [])));

    foreach (['solicitudes.cliente.cambiar_celular', 'proveedores.proveedor.cambiar_celular', 'proveedores.operador.cambiar_celular'] as $codigo) {
        expect($permisos)->toHaveKey($codigo)->and($deApp)->not->toContain($codigo);
    }
});

test('la ficha ofrece el formulario «Cambiar celular» con el celular actual', function () {
    $html = view('components.organisms.cuentas.cambiar-celular', [
        'celular' => ['actual' => '+59172288410', 'url' => '/panel/cuentas/clientes/7/celular'],
        'modalBase' => 'cliente',
        'nombre' => 'Luis Antelo',
        'errors' => new ViewErrorBag,
    ])->render();

    expect($html)->toContain('action="/panel/cuentas/clientes/7/celular"')
        ->and($html)->toContain('name="telefono"')
        ->and($html)->toContain('form="cliente-celular-form"')
        ->and($html)->toContain('+59172288410')
        ->and($html)->toContain(e(__('proveedores.celular.boton')));
});
