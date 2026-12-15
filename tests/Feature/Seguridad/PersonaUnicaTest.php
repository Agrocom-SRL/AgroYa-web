<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Contratos\CuentaYaRegistrada;
use App\Dominios\Seguridad\Contratos\DatosDePersona;
use App\Dominios\Seguridad\Contratos\RegistroCuentas;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Dominio\TipoDocumento;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * Persona única (ADR 0046, puntos 7 a 9; plan de cuentas, fase A3): una persona real es una fila de
 * `sec_personas`, identificada por su documento normalizado, y tiene a lo sumo UNA cuenta de cliente
 * y UNA de proveedor. Cambiar de teléfono no abre otra cuenta del mismo tipo. El `409` no revela
 * datos de nadie. Contra el esquema real (SQLite en memoria) y las rutas reales del registro.
 */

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
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'elimina_fecha_nacimiento',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** @param  array<string, mixed>  $cambios */
function datosDeCliente(string $username, string $telefono, array $cambios = []): array
{
    return [
        ...Autorregistro::campos("{$username}@correo.test"),
        'tipo' => 'persona', 'nombre' => 'Rosa Condori Vargas', 'username' => $username, 'password' => 'Clave1234', 'telefono' => $telefono,
        'documento_tipo' => 'ci', 'documento_numero' => '7845123 SC', 'nombres' => 'Rosa', 'apellidos' => 'Condori Vargas',
        ...$cambios,
    ];
}

/** @param  array<string, mixed>  $cambios */
function datosDeProveedor(string $username, string $telefono, array $cambios = []): array
{
    return [
        ...Autorregistro::campos("{$username}@correo.test"),
        'tipo' => 'independiente', 'nombre' => 'Rosa Condori Vargas', 'username' => $username, 'password' => 'Clave1234', 'telefono' => $telefono,
        'razon_social' => 'Rosa Condori', 'documento_fiscal' => '5566'.crc32($username) % 1000,
        'nombres' => 'Rosa', 'apellidos' => 'Condori Vargas', 'documento_identidad' => '7845123 SC',
        ...$cambios,
    ];
}

/**
 * El cuerpo del `409 cuenta_ya_registrada` que el alta lanza al chocar (el registro con usuario y contraseña se retiró,
 * ADR 0082 etapa 3; el registro por celular responde el mismo cuerpo).
 *
 * @return array<string, mixed>
 */
function cuerpoDelChoque(Closure $alta): array
{
    try {
        $alta();
    } catch (CuentaYaRegistrada $choque) {
        return $choque->cuerpo();
    }

    throw new RuntimeException('El alta no chocó.');
}

it('una persona con su documento tiene una sola cuenta de cliente: otro teléfono no abre otra', function () {
    Autorregistro::cliente(datosDeCliente('rosa.uno', '+59170000001'));

    $segunda = cuerpoDelChoque(fn () => Autorregistro::cliente(datosDeCliente('rosa.dos', '+59170000002')));

    expect($segunda['codigo'])->toBe('cuenta_ya_registrada')
        ->and($segunda['tipo_cuenta'])->toBe('cliente')
        ->and(DB::table('sec_usuarios')->where('tipo_cuenta', 'cliente')->count())->toBe(1)
        ->and(DB::table('sec_personas')->count())->toBe(1)
        ->and(DB::table('sol_clientes')->count())->toBe(1);
});

it('el registro ignora la fecha de nacimiento si la app vieja la envía y no la guarda (ADR 0075)', function () {
    Autorregistro::cliente(datosDeCliente('rosa.uno', '+59170000001', ['fecha_nacimiento' => '1985-03-02']));

    expect(Schema::hasColumn('sec_personas', 'fecha_nacimiento'))->toBeFalse()
        ->and(Schema::hasColumn('prv_proveedores', 'fecha_nacimiento'))->toBeFalse()
        ->and(DB::table('sec_personas')->count())->toBe(1);
});

it('el documento se compara normalizado: mayúsculas, sin espacios ni puntos', function (string $variante) {
    Autorregistro::cliente(datosDeCliente('rosa.uno', '+59170000001', ['documento_numero' => '7845123 SC']));

    expect(fn () => Autorregistro::cliente(datosDeCliente('rosa.dos', '+59170000002', ['documento_numero' => $variante])))->toThrow(CuentaYaRegistrada::class);

    expect(DB::table('sec_personas')->count())->toBe(1)
        ->and(DB::table('sec_personas')->value('documento_numero'))->toBe('7845123SC');
})->with(['7845123sc', '7.845.123 SC', ' 7845123  Sc ']);

it('el mismo número con otro tipo de documento es otra persona', function () {
    Autorregistro::cliente(datosDeCliente('rosa.uno', '+59170000001'));

    Autorregistro::cliente(datosDeCliente('rosa.dos', '+59170000002', ['documento_tipo' => 'pasaporte']));

    expect(DB::table('sec_personas')->count())->toBe(2);
});

it('una persona que ya es cliente puede registrarse como proveedor: misma persona, otra cuenta, sin sobrescribir sus datos', function () {
    Autorregistro::cliente(datosDeCliente('rosa.cliente', '+59170000001'));

    Autorregistro::proveedor(datosDeProveedor('rosa.operador', '+59170000009', ['nombres' => 'Rosa María', 'apellidos' => 'Condori']));

    $cuentas = DB::table('sec_usuarios')->orderBy('id')->get(['tipo_cuenta', 'persona_id', 'persona_datos_difieren']);

    expect(DB::table('sec_personas')->count())->toBe(1)
        ->and($cuentas->pluck('tipo_cuenta')->all())->toBe(['cliente', 'proveedor'])
        ->and($cuentas[0]->persona_id)->toBe($cuentas[1]->persona_id)
        // Los datos de la persona son los del primer registro: el segundo no los pisa…
        ->and(DB::table('sec_personas')->value('nombres'))->toBe('Rosa')
        ->and(DB::table('sec_personas')->value('apellidos'))->toBe('Condori Vargas')
        // …y la cuenta cuyos datos no coinciden queda marcada para quien revisa.
        ->and((bool) $cuentas[0]->persona_datos_difieren)->toBeFalse()
        ->and((bool) $cuentas[1]->persona_datos_difieren)->toBeTrue();
});

it('una persona con una cuenta de proveedor no abre otra, pero sí una de cliente', function () {
    Autorregistro::proveedor(datosDeProveedor('rosa.uno', '+59170000001'));

    expect(cuerpoDelChoque(fn () => Autorregistro::proveedor(datosDeProveedor('rosa.dos', '+59170000002')))['tipo_cuenta'])->toBe('proveedor');
    Autorregistro::cliente(datosDeCliente('rosa.cliente', '+59170000003'));

    expect(DB::table('sec_usuarios')->where('tipo_cuenta', 'proveedor')->count())->toBe(1)
        ->and(DB::table('sec_personas')->count())->toBe(1);
});

it('el 409 no revela datos de nadie ni cuál de los dos datos chocó', function (string $quien) {
    Autorregistro::cliente(datosDeCliente('rosa.uno', '+59170000001'));

    $cambios = $quien === 'telefono'
        ? ['documento_numero' => '9999999']
        : [];
    $telefono = $quien === 'telefono' ? '+59170000001' : '+59170000077';

    $cuerpo = cuerpoDelChoque(fn () => Autorregistro::cliente(datosDeCliente('otra.cuenta', $telefono, $cambios)));

    expect(array_keys($cuerpo))->toEqualCanonicalizing(['message', 'codigo', 'tipo_cuenta'])
        ->and(json_encode($cuerpo))->not->toContain('Rosa')->not->toContain('7845123')->not->toContain('70000001')->not->toContain('rosa.uno');
})->with(['teléfono', 'documento']);

it('el mismo mensaje responde la persona repetida y el teléfono repetido', function () {
    Autorregistro::cliente(datosDeCliente('rosa.uno', '+59170000001'));

    $porTelefono = cuerpoDelChoque(fn () => Autorregistro::cliente(datosDeCliente('a.b', '+59170000001', ['documento_numero' => '1111111'])));
    $porDocumento = cuerpoDelChoque(fn () => Autorregistro::cliente(datosDeCliente('c.d', '+59170000055')));

    expect($porTelefono)->toBe($porDocumento);
});

it('mientras la app del cliente no envía documento, la cuenta se crea sin persona (transitorio)', function () {
    $datos = datosDeCliente('rosa.uno', '+59170000001');
    unset($datos['documento_tipo'], $datos['documento_numero'], $datos['nombres'], $datos['apellidos']);

    Autorregistro::cliente($datos);

    expect(DB::table('sec_usuarios')->value('persona_id'))->toBeNull()
        ->and(DB::table('sec_personas')->count())->toBe(0);
});

it('el índice único de la base es la última defensa: la misma persona no tiene dos cuentas del mismo tipo', function () {
    $cuentas = app(RegistroCuentas::class);
    $persona = new DatosDePersona('ci', '123456', 'Luis', 'Antelo');

    $cuentas->crear('Luis', 'luis.uno', null, 'Clave1234', TipoCuenta::Cliente, ['cliente'], '+59170000001', $persona);
    $personaId = (int) DB::table('sec_personas')->value('id');

    // Saltando las comprobaciones del caso de uso, el índice sigue frenando la segunda.
    expect(fn () => DB::table('sec_usuarios')->insert([
        'name' => 'Otro', 'username' => 'luis.dos', 'password' => 'x', 'type' => 'interno', 'tipo_cuenta' => 'cliente',
        'persona_id' => $personaId, 'state' => true, 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(QueryException::class);

    // La del otro tipo sí entra.
    DB::table('sec_usuarios')->insert([
        'name' => 'Luis', 'username' => 'luis.operador', 'password' => 'x', 'type' => 'interno', 'tipo_cuenta' => 'proveedor',
        'persona_id' => $personaId, 'state' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(DB::table('sec_usuarios')->where('persona_id', $personaId)->count())->toBe(2);
});

it('una cuenta dada de baja libera su lugar en el índice pero la persona sigue siendo la misma', function () {
    $cuentas = app(RegistroCuentas::class);
    $persona = new DatosDePersona('ci', '123456', 'Luis', 'Antelo');

    $uno = $cuentas->crear('Luis', 'luis.uno', null, 'Clave1234', TipoCuenta::Cliente, ['cliente'], '+59170000001', $persona);
    DB::table('sec_usuarios')->where('id', $uno)->update(['deleted_at' => now()]);

    $dos = $cuentas->crear('Luis', 'luis.dos', null, 'Clave1234', TipoCuenta::Cliente, ['cliente'], '+59170000001', $persona);

    expect($dos)->not->toBe($uno)
        ->and(DB::table('sec_personas')->count())->toBe(1);
});

it('el número de documento se normaliza igual en un solo lugar', function () {
    expect(TipoDocumento::normalizarNumero('  7.845.123 sc '))->toBe('7845123SC')
        ->and(TipoDocumento::normalizarNumero('ab-12'))->toBe('AB-12')
        ->and(TipoDocumento::normalizarNombre('  Rosa   MARÍA '))->toBe('rosa maría');
});

it('el independiente se registra sin licencia y su operador queda sin ella', function () {
    Autorregistro::proveedor(datosDeProveedor('rosa.sinlicencia', '+59170000011'));

    $operador = DB::table('prv_operadores')->first();

    expect($operador->licencia_numero)->toBeNull()
        ->and($operador->licencia_vence)->toBeNull()
        ->and($operador->categoria_habilitacion)->toBeNull();
});

it('los datos de licencia que envíe una app anterior no se guardan (ADR 0054)', function () {
    $datos = datosDeProveedor('rosa.conlicencia', '+59170000012', [
        'licencia_numero' => 'L-100', 'licencia_vence' => now()->addYear()->toDateString(), 'categoria_habilitacion' => 'A',
    ]);

    Autorregistro::proveedor($datos);

    $operador = DB::table('prv_operadores')->first();

    expect($operador->licencia_numero)->toBeNull()
        ->and($operador->licencia_vence)->toBeNull()
        ->and($operador->categoria_habilitacion)->toBeNull();
});
