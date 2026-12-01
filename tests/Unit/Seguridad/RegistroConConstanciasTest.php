<?php

use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Proveedores\Infraestructura\Http\Requests\RegistrarProveedorRequest;
use App\Dominios\Seguridad\Aplicacion\AnonimizarCuentaDeSeguridad;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Contratos\VersionLegalDesactualizada;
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
 * El autorregistro desde las dos apps (ADR 0046, puntos 24 y 31; `tiendas-y-privacidad.md` 1.8): exige el correo de
 * respaldo, la declaración «Soy mayor de 18 años» y las versiones vigentes de los términos y la privacidad, y guarda
 * la constancia (`sec_aceptaciones`, solo se inserta, y `sec_user.mayoria_declarada_en`). Las altas de la oficina
 * siguen sin esas exigencias. Contra el esquema real (las migraciones, en SQLite en memoria) y los casos de uso reales.
 */

uses(TestCase::class);

const UUID_DISPOSITIVO_REGISTRO = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    Event::fake([ProveedorRegistrado::class]);
    Carbon::setTestNow('2026-12-02 10:00:00');
    config([
        'legal.documentos.terminos.version' => '2026-2',
        'legal.documentos.privacidad.version' => '2026-2',
        'legal.urls.terminos' => 'https://drones.agrocom.com.bo/terminos',
        'legal.urls.privacidad' => null,
    ]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_user_table',
        'agrega_foto_perfil_a_sec_user',
        'agrega_tipo_cuenta_a_sec_user',
        'crea_sec_personas_y_telefono_de_cuenta',
        ...Autorregistro::MIGRACIONES,
        'create_sec_role_table',
        'create_sec_user_role_table',
        'create_sec_token_dispositivo_table',
        'create_sec_user_preferencia_table',
        'crea_sec_codigos_verificacion',
        'create_sol_zonas_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'agrega_reputacion_a_sol_clientes',
        'lleva_sol_clientes_al_ciclo_de_aprobacion',
        'agrega_motivo_estado_a_sol_clientes',
        'crea_sol_cliente_contactos',
        'create_prv_proveedores_table',
        'create_prv_pilotos_table',
        'agrega_negociacion_a_sol_solicitudes_servicio',
        'agrega_ubicacion_a_sol_terrenos',
        'agrega_ubicacion_a_sol_solicitudes_servicio',
        'retira_zonas',
    ]);

    foreach (['prv_pilotos', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_user_role', 'sec_user', 'sec_personas', 'sec_role'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'piloto'] as $rol) {
        DB::table('sec_role')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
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
        'documento_identidad' => '7845123', 'fecha_nacimiento' => '1988-04-12',
        'licencia_numero' => 'RPA-2291', 'licencia_vence' => '2027-06-30', 'categoria_habilitacion' => 'A',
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

test('la licencia del proveedor es opcional, pero no a medias', function () {
    $reglas = (new RegistrarProveedorRequest)->rules();
    $sinLicencia = autorregistroDeProveedor();
    unset($sinLicencia['licencia_numero'], $sinLicencia['licencia_vence'], $sinLicencia['categoria_habilitacion']);

    expect(camposConError($reglas, $sinLicencia))->toBe([])
        ->and(camposConError($reglas, [...$sinLicencia, 'licencia_numero' => 'RPA-1']))->toBe(['licencia_vence', 'categoria_habilitacion'])
        ->and(camposConError($reglas, [...$sinLicencia, 'licencia_vence' => '2027-06-30', 'categoria_habilitacion' => 'A']))->toBe(['licencia_numero'])
        ->and(camposConError($reglas, autorregistroDeProveedor(cambios: ['licencia_vence' => '2020-01-01'])))->toBe(['licencia_vence']);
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

// --- Versión vigente y constancia (los casos de uso) ----------------------------------------------------------

test('una versión vieja de los términos no crea nada y responde version_legal_desactualizada con las vigentes', function () {
    $datos = autorregistroDeCliente('rosa.vieja', ['acepta_terminos_version' => '2026-1']);

    try {
        app(RegistrarCliente::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Cliente));
        $this->fail('Se esperaba VersionLegalDesactualizada.');
    } catch (VersionLegalDesactualizada $excepcion) {
        $cuerpo = $excepcion->cuerpo();

        expect($cuerpo['codigo'])->toBe('version_legal_desactualizada')
            ->and(array_keys($cuerpo['errors']))->toBe(['acepta_terminos_version'])
            ->and($cuerpo['vigentes']['terminos']['version'])->toBe('2026-2')
            ->and($cuerpo['vigentes']['privacidad']['version'])->toBe('2026-2');
    }

    expect(DB::table('sec_user')->count())->toBe(0)
        ->and(DB::table('sol_clientes')->count())->toBe(0)
        ->and(DB::table('sec_aceptaciones')->count())->toBe(0);
});

test('una versión vieja de la privacidad también se rechaza en el registro del proveedor', function () {
    $datos = autorregistroDeProveedor('carlos.viejo', ['acepta_privacidad_version' => '2026-1']);

    expect(fn () => app(RegistrarProveedor::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Proveedor)))
        ->toThrow(fn (VersionLegalDesactualizada $e) => expect($e->campos)->toBe(['acepta_privacidad_version']));

    expect(DB::table('sec_user')->count())->toBe(0)
        ->and(DB::table('prv_proveedores')->count())->toBe(0);
});

test('el cliente que cumple todo queda creado con su correo, su declaración y una aceptación por documento', function () {
    $datos = autorregistroDeCliente();

    $cliente = app(RegistrarCliente::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Cliente));
    $cuenta = DB::table('sec_user')->where('id', $cliente->usuario_id)->first();
    $aceptaciones = DB::table('sec_aceptaciones')->where('usuario_id', $cliente->usuario_id)->orderBy('documento')->get();

    expect($cuenta->email)->toBe('rosa.condori@correo.test')
        ->and(Carbon::parse($cuenta->mayoria_declarada_en)->toDateTimeString())->toBe('2026-12-02 10:00:00')
        ->and($aceptaciones->pluck('documento')->all())->toBe(['privacidad', 'terminos'])
        ->and($aceptaciones->pluck('version')->unique()->all())->toBe(['2026-2'])
        ->and($aceptaciones->pluck('app')->unique()->all())->toBe(['cliente'])
        ->and($aceptaciones->pluck('uuid_dispositivo')->unique()->all())->toBe([UUID_DISPOSITIVO_REGISTRO])
        ->and(Carbon::parse($aceptaciones->first()->aceptado_en)->toDateTimeString())->toBe('2026-12-02 10:00:00');
});

test('el proveedor que cumple todo queda creado con la constancia de la app del proveedor', function () {
    $datos = autorregistroDeProveedor();
    unset($datos['uuid_dispositivo']);

    $proveedor = app(RegistrarProveedor::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Proveedor));
    $usuarioId = $proveedor->usuario_titular_id;

    expect(DB::table('sec_user')->where('id', $usuarioId)->value('mayoria_declarada_en'))->not->toBeNull()
        ->and(DB::table('sec_aceptaciones')->where('usuario_id', $usuarioId)->where('app', 'proveedor')->count())->toBe(2)
        ->and(DB::table('sec_aceptaciones')->where('usuario_id', $usuarioId)->whereNotNull('uuid_dispositivo')->count())->toBe(0);
});

test('regresión: el alta de la oficina, sin constancia, crea la cuenta sin aceptaciones ni declaración', function () {
    $cliente = app(RegistrarCliente::class)->ejecutar(['tipo' => 'persona', 'nombre' => 'Rosa', 'username' => 'rosa.oficina', 'email' => null, 'password' => 'abcd', 'telefono' => '70012345', 'razon_social' => null, 'documento_fiscal' => null]);

    expect(DB::table('sec_user')->where('id', $cliente->usuario_id)->value('mayoria_declarada_en'))->toBeNull()
        ->and(DB::table('sec_aceptaciones')->count())->toBe(0);
});

test('al eliminar la cuenta la constancia se conserva sin el identificador del dispositivo', function () {
    $datos = autorregistroDeCliente();
    $cliente = app(RegistrarCliente::class)->ejecutar($datos, ConstanciaDeRegistro::desdeRegistro($datos, TipoCuenta::Cliente));

    app(AnonimizarCuentaDeSeguridad::class)->ejecutar($cliente->usuario_id);

    expect(DB::table('sec_aceptaciones')->where('usuario_id', $cliente->usuario_id)->count())->toBe(2)
        ->and(DB::table('sec_aceptaciones')->whereNotNull('uuid_dispositivo')->count())->toBe(0)
        ->and(DB::table('sec_user')->where('id', $cliente->usuario_id)->value('mayoria_declarada_en'))->not->toBeNull();
});

// --- GET /api/legal/vigentes ----------------------------------------------------------------------------------

test('las versiones vigentes salen de config/legal.php, con la página configurada o la ruta propia', function () {
    $cuerpo = app(LegalController::class)->vigentes()->getData(true);

    expect($cuerpo['terminos'])->toBe(['version' => '2026-2', 'vigente_desde' => config('legal.documentos.terminos.vigente_desde'), 'url' => 'https://drones.agrocom.com.bo/terminos'])
        ->and($cuerpo['privacidad']['url'])->toBe(route('legal.privacidad'))
        ->and($cuerpo['edad_minima'])->toBe(18)
        ->and(array_keys($cuerpo['contacto']))->toBe(['correo', 'telefono', 'whatsapp']);
});
