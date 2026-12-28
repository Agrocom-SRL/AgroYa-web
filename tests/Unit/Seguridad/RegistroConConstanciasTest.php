<?php

use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorRequest;
use App\Dominios\Seguridad\Aplicacion\AnonimizarCuentaDeSeguridad;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Http\Controllers\Api\LegalController;
use App\Dominios\Solicitudes\Aplicacion\RegistrarCliente;
use App\Dominios\Solicitudes\Infraestructura\Http\Requests\RegistrarClienteRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * El autorregistro desde las dos apps (ADR 0046, punto 24; `tiendas-y-privacidad.md` 1.8): exige el correo de
 * respaldo. Hasta el 2026-12-22 también exigía la declaración «Soy mayor de 18 años» y las versiones vigentes de los
 * términos y la privacidad, y guardaba la constancia (`sec_aceptaciones`, y `sec_usuarios.mayoria_declarada_en`):
 * decisión del dueño, se retiró por completo (no se exige, no se guarda, no se muestra en el panel). Las altas de la
 * oficina siguen sin exigencias de contacto. Contra el esquema real (las migraciones, en SQLite en memoria) y los
 * casos de uso reales.
 */

uses(TestCase::class);

const UUID_DISPOSITIVO_REGISTRO = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    Event::fake([ProveedorRegistrado::class]);
    Carbon::setTestNow('2026-12-02 10:00:00');
    config([
        'legal.documentos.terminos.version' => '2026-2',
        'legal.documentos.privacidad.version' => '2026-2',
        'legal.urls.terminos' => 'https://agroya.com.bo/terminos',
        'legal.urls.privacidad' => null,
    ]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sec_usuario_preferencias_table',
        'create_sec_codigos_verificacion_table',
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

    foreach (['prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function autorregistroDeCliente(string $username = 'rosa.condori', array $cambios = []): array
{
    return [
        ...Autorregistro::campos("{$username}@correo.test"),
        'tipo' => 'persona', 'nombre' => 'Rosa Condori Vargas', 'username' => $username, 'password' => 'abcd', 'telefono' => '70012345',
        'uuid_dispositivo' => UUID_DISPOSITIVO_REGISTRO,
        ...$cambios,
    ];
}

/** @return array<string, mixed> */
function autorregistroDeProveedor(string $username = 'carlos.mamani', array $cambios = []): array
{
    return [
        ...Autorregistro::campos("{$username}@correo.test"),
        'tipo' => 'independiente', 'nombre' => 'Carlos Mamani', 'username' => $username, 'password' => 'abcd', 'telefono' => '70012399',
        'razon_social' => 'Carlos Mamani', 'documento_fiscal' => '4521897012', 'nombres' => 'Carlos', 'apellidos' => 'Mamani Quispe',
        'documento_identidad' => '7845123',
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $reglas
 * @param  array<string, mixed>  $datos
 * @return list<string> los campos con error
 */
function camposConError(array $reglas, array $datos): array
{
    return array_keys(Validator::make($datos, $reglas)->errors()->toArray());
}

// --- Validación del autorregistro (los 422 de los FormRequest) ----------------------------------------------

dataset('autorregistros', [
    'cliente' => [fn (): array => (new RegistrarClienteRequest)->rules(), fn (): array => autorregistroDeCliente()],
    'proveedor' => [fn (): array => (new RegistrarProveedorRequest)->rules(), fn (): array => autorregistroDeProveedor()],
]);

test('el autorregistro completo pasa la validación', function (Closure $reglas, Closure $datos) {
    expect(camposConError($reglas(), $datos()))->toBe([]);
})->with('autorregistros');

test('el registro del proveedor no pide ni valida la licencia (ADR 0054)', function () {
    $reglas = (new RegistrarProveedorRequest)->rules();

    expect(camposConError($reglas, autorregistroDeProveedor()))->toBe([])
        ->and(array_keys($reglas))->not->toContain('licencia_numero', 'licencia_vence', 'categoria_habilitacion')
        ->and(camposConError($reglas, autorregistroDeProveedor(cambios: ['licencia_vence' => '2020-01-01'])))->toBe([]);
});

test('sin correo de respaldo responde 422 en el correo', function (Closure $reglas, Closure $datos) {
    $cuerpo = $datos();
    unset($cuerpo['email']);

    expect(camposConError($reglas(), $cuerpo))->toBe(['email'])
        ->and(camposConError($reglas(), [...$datos(), 'email' => null]))->toBe(['email'])
        ->and(camposConError($reglas(), [...$datos(), 'email' => 'no-es-correo']))->toBe(['email']);
})->with('autorregistros');

test('sin declarar la mayoría de edad, o declarándola en falso, responde 422', function (Closure $reglas, Closure $datos) {
    $cuerpo = $datos();
    unset($cuerpo['mayor_de_edad']);

    expect(camposConError($reglas(), $cuerpo))->toBe(['mayor_de_edad'])
        ->and(camposConError($reglas(), [...$datos(), 'mayor_de_edad' => false]))->toBe(['mayor_de_edad']);
})->with('autorregistros');

test('sin las versiones aceptadas de los términos y la privacidad responde 422 en las dos', function (Closure $reglas, Closure $datos) {
    $cuerpo = $datos();
    unset($cuerpo['acepta_terminos_version'], $cuerpo['acepta_privacidad_version']);

    expect(camposConError($reglas(), $cuerpo))->toBe(['acepta_terminos_version', 'acepta_privacidad_version']);
})->with('autorregistros');

test('el mensaje de la mayoría de edad y el del correo dicen para qué son', function () {
    $peticion = new RegistrarClienteRequest;
    $cuerpo = autorregistroDeCliente('x.y', ['mayor_de_edad' => false]);
    unset($cuerpo['email']);

    $errores = Validator::make($cuerpo, $peticion->rules(), $peticion->messages())->errors();

    expect($errores->first('mayor_de_edad'))->toBe(__('seguridad.legal.mayoria_requerida'))
        ->and($errores->first('email'))->toBe(__('seguridad.legal.correo_requerido'));
});

test('regresión: las reglas del alta de la oficina no piden correo, declaración ni versiones', function () {
    $cliente = ['tipo' => 'persona', 'nombre' => 'Rosa', 'username' => 'rosa.oficina', 'password' => 'abcd', 'telefono' => '70012345'];
    $proveedor = autorregistroDeProveedor('carlos.oficina');
    unset($proveedor['email'], $proveedor['mayor_de_edad'], $proveedor['acepta_terminos_version'], $proveedor['acepta_privacidad_version']);

    expect(camposConError(RegistrarClienteRequest::reglasDeRegistro(), $cliente))->toBe([])
        ->and(camposConError(RegistrarProveedorRequest::reglasDeRegistro(), $proveedor))->toBe([]);
});

// --- Retiro de la aceptación por cuenta (decisión del dueño, 2026-12-22) --------------------------------------
//
// Estos casos de uso son los del alta de la oficina: no guardan ninguna aceptación. La aceptación única (ADR 0108) la
// guarda el registro por celular o, en estas cuentas, el primer ingreso ({@see ReaceptacionLegalTest}). Una versión
// vieja de los términos o de la privacidad no bloquea el alta. `ConstanciaDeRegistro` solo sigue existiendo por el token de
// verificación del teléfono (ADR 0071): las versiones que trae ya no se usan para nada.

test('una versión vieja de los términos ya no bloquea el registro del cliente, y no crea ninguna aceptación', function () {
    $datos = autorregistroDeCliente('rosa.vieja', ['acepta_terminos_version' => '2026-1']);

    $cliente = app(RegistrarCliente::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Cliente));

    expect(DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->exists())->toBeTrue()
        ->and(DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('mayoria_declarada_en'))->toBeNull()
        ->and(DB::table('sec_aceptaciones')->count())->toBe(0);
});

test('una versión vieja de la privacidad tampoco bloquea el registro del proveedor', function () {
    $datos = autorregistroDeProveedor('carlos.viejo', ['acepta_privacidad_version' => '2026-1']);

    $proveedor = app(RegistrarProveedor::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Proveedor));

    expect(DB::table('prv_proveedores')->where('id', $proveedor->id)->exists())->toBeTrue()
        ->and(DB::table('sec_aceptaciones')->count())->toBe(0);
});

test('el cliente que se autorregistra queda creado con su correo y sin ninguna aceptación', function () {
    $datos = autorregistroDeCliente();

    $cliente = app(RegistrarCliente::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Cliente));
    $cuenta = DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->first();

    expect($cuenta->email)->toBe('rosa.condori@correo.test')
        ->and($cuenta->mayoria_declarada_en)->toBeNull()
        ->and(DB::table('sec_aceptaciones')->where('usuario_id', $cliente->usuario_id)->count())->toBe(0);
});

test('el proveedor que se autorregistra queda creado sin ninguna aceptación', function () {
    $datos = autorregistroDeProveedor();
    unset($datos['uuid_dispositivo']);

    $proveedor = app(RegistrarProveedor::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Proveedor));
    $usuarioId = $proveedor->usuario_titular_id;

    expect(DB::table('sec_usuarios')->where('id', $usuarioId)->value('mayoria_declarada_en'))->toBeNull()
        ->and(DB::table('sec_aceptaciones')->where('usuario_id', $usuarioId)->count())->toBe(0);
});

test('regresión: el alta de la oficina, sin constancia, crea la cuenta sin aceptaciones ni declaración', function () {
    $cliente = app(RegistrarCliente::class)->ejecutar(['tipo' => 'persona', 'nombre' => 'Rosa', 'username' => 'rosa.oficina', 'email' => null, 'password' => 'abcd', 'telefono' => '70012345', 'razon_social' => null, 'documento_fiscal' => null]);

    expect(DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('mayoria_declarada_en'))->toBeNull()
        ->and(DB::table('sec_aceptaciones')->count())->toBe(0);
});

test('eliminar una cuenta que nunca aceptó no falla ni crea filas', function () {
    $datos = autorregistroDeCliente();
    $cliente = app(RegistrarCliente::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Cliente));

    app(AnonimizarCuentaDeSeguridad::class)->ejecutar($cliente->usuario_id);

    expect(DB::table('sec_aceptaciones')->count())->toBe(0);
});

// --- GET /api/legal/vigentes ----------------------------------------------------------------------------------

test('las versiones vigentes salen de config/legal.php, con la página configurada o la ruta propia', function () {
    $cuerpo = app(LegalController::class)->vigentes()->getData(true);

    expect($cuerpo['terminos'])->toBe(['version' => '2026-2', 'vigente_desde' => config('legal.documentos.terminos.vigente_desde'), 'url' => 'https://agroya.com.bo/terminos'])
        ->and($cuerpo['privacidad']['url'])->toBe(route('legal.privacidad'))
        ->and($cuerpo['edad_minima'])->toBe(18)
        ->and(array_keys($cuerpo['contacto']))->toBe(['correo', 'telefono']);
});
