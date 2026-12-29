<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Contratos\CuentaDuplicada;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Dominio\NumeroDeTelefono;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * Teléfono y correo únicos POR TIPO de cuenta (ADR 0046, puntos 24 a 26 y 29; plan de cuentas,
 * fase A3). El mismo teléfono puede estar en una cuenta de cliente y en una de proveedor, nunca
 * en dos del mismo tipo; los formatos equivalentes del mismo número colisionan; el `409` tiene un
 * tope por IP, teléfono y documento; el login acepta el teléfono. El código de verificación por
 * SMS NO se construye acá (no hay proveedor): el teléfono no se presenta como verificado.
 */

beforeEach(function () {
    // Acá se prueba el tope del `409`, no el límite general del registro (que tiene su propia prueba).
    RateLimiter::for('registro-publico', fn () => Limit::none());
    Cache::flush();
    Event::fake([ProveedorRegistrado::class]);

    Esquema::migrar([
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
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_tokens_dispositivo', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** @param  array<string, mixed>  $cambios */
function clienteSimple(string $username, string $telefono, array $cambios = []): array
{
    return [...Autorregistro::campos("{$username}@correo.test"), 'tipo' => 'persona', 'nombre' => 'Luis Antelo', 'username' => $username, 'password' => 'Clave1234', 'telefono' => $telefono, ...$cambios];
}

/** @param  array<string, mixed>  $cambios */
function proveedorSimple(string $username, string $telefono, array $cambios = []): array
{
    static $secuencia = 0;
    $secuencia++;

    return [
        ...Autorregistro::campos("{$username}@correo.test"),
        'tipo' => 'independiente', 'nombre' => 'Luis Antelo', 'username' => $username, 'password' => 'Clave1234', 'telefono' => $telefono,
        'razon_social' => 'Luis Antelo', 'documento_fiscal' => "NIT{$secuencia}", 'nombres' => 'Luis', 'apellidos' => 'Antelo',
        'documento_identidad' => "DOC{$secuencia}",
        ...$cambios,
    ];
}

// --- Formato: E.164, Bolivia por defecto ------------------------------------------------------

it('normaliza el teléfono a E.164, con Bolivia por defecto', function (string $crudo, ?string $esperado) {
    expect(NumeroDeTelefono::normalizar($crudo))->toBe($esperado);
})->with([
    'celular nacional' => ['70012345', '+59170012345'],
    'con espacios y guion' => ['700 123-45', '+59170012345'],
    'con el prefijo y el más' => ['+591 70012345', '+59170012345'],
    'con 00' => ['00591 70012345', '+59170012345'],
    'con 591 sin más' => ['59170012345', '+59170012345'],
    'con paréntesis' => ['(591) 700-12345', '+59170012345'],
    'otro país' => ['+54 9 11 5555 1234', '+5491155551234'],
    'otro país con 00' => ['0054 9 11 5555 1234', '+5491155551234'],
    'vacío' => ['', null],
    'letras' => ['70012345abc', null],
    'muy corto' => ['7001', null],
    'nacional que no es celular' => ['20012345', null],
    'Bolivia con un dígito de más' => ['+591 700123456', null],
    'sin dígitos' => ['+++', null],
]);

// --- Unicidad por tipo (con el caso de uso del alta: el registro con usuario y contraseña se retiró, ADR 0086 etapa 3) ---

it('dos clientes con el mismo teléfono: el segundo choca con cuenta_ya_registrada', function () {
    Autorregistro::cliente(clienteSimple('luis.uno', '+59170012345'));

    expect(fn () => Autorregistro::cliente(clienteSimple('luis.dos', '+59170012345')))->toThrow(CuentaYaRegistrada::class);
    expect(DB::table('sec_usuarios')->count())->toBe(1);
});

it('un cliente y un proveedor pueden compartir el teléfono', function () {
    Autorregistro::cliente(clienteSimple('luis.cliente', '+59170012345'));
    Autorregistro::proveedor(proveedorSimple('luis.operador', '+59170012345'));

    expect(DB::table('sec_usuarios')->where('telefono', '+59170012345')->pluck('tipo_cuenta')->sort()->values()->all())->toBe(['cliente', 'proveedor']);
});

it('dos proveedores con el mismo teléfono: el segundo choca con cuenta_ya_registrada', function () {
    Autorregistro::proveedor(proveedorSimple('luis.uno', '+59170012345'));

    expect(fn () => Autorregistro::proveedor(proveedorSimple('luis.dos', '+59170012345')))->toThrow(CuentaYaRegistrada::class);
});

it('una cuenta dada de baja libera su teléfono', function () {
    Autorregistro::cliente(clienteSimple('luis.uno', '+59170012345'));
    DB::table('sec_usuarios')->update(['deleted_at' => now()]);

    Autorregistro::cliente(clienteSimple('luis.dos', '+59170012345'));
    expect(DB::table('sec_usuarios')->whereNull('deleted_at')->count())->toBe(1);
});

it('el índice único de la base frena el mismo teléfono en dos cuentas del mismo tipo', function () {
    $fila = fn (string $username, string $tipo) => [
        'name' => $username, 'username' => $username, 'password' => 'x', 'type' => 'interno', 'tipo_cuenta' => $tipo,
        'telefono' => '+59170012345', 'state' => true, 'created_at' => now(), 'updated_at' => now(),
    ];

    DB::table('sec_usuarios')->insert($fila('uno', 'cliente'));
    DB::table('sec_usuarios')->insert($fila('dos', 'proveedor'));

    expect(fn () => DB::table('sec_usuarios')->insert($fila('tres', 'cliente')))->toThrow(QueryException::class);
});

it('el mismo correo con otras mayúsculas no abre otra cuenta del mismo tipo y sí una del otro', function () {
    Autorregistro::cliente(clienteSimple('luis.uno', '+59170012345', ['email' => 'luis@correo.test']));

    expect(fn () => Autorregistro::cliente(clienteSimple('luis.dos', '+59170054321', ['email' => ' Luis@Correo.TEST '])))->toThrow(CuentaDuplicada::class);

    Autorregistro::proveedor(proveedorSimple('luis.operador', '+59170054321', ['email' => 'LUIS@correo.test']));

    expect(DB::table('sec_usuarios')->orderBy('id')->pluck('email')->all())->toBe(['luis@correo.test', 'luis@correo.test']);
});
