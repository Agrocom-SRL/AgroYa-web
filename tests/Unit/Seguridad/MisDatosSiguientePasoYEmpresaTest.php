<?php

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\SiguientePasoDeVerificacion;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;
use Tests\TestCase;

/*
 * «Mis datos» (`GET/PATCH /api/cuenta/mis-datos`): lo que cuenta como pendiente por subir, el `siguiente_paso`
 * derivado y la edición de `empresa` (ADR 0096, punto 3) por cliente, proveedor independiente y operador de una
 * empresa. `documentos_por_subir` reusa `VerificacionDocumental::sinSubir` (que ya resuelve los sujetos
 * equivalentes del independiente); `empresa` se escribe por los contratos de `Solicitudes` y `Proveedores`, nunca
 * por un modelo ajeno (ADR 0003).
 */

uses(TestCase::class);

const UUID_SP_MIS_DATOS = '2c8a6b4e-9d3f-4a51-8b7c-5e9f0a1d2b3c';

beforeEach(function () {
    RateLimiter::clear('registro-publico');
    Cache::flush();
    Event::fake([ProveedorRegistrado::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'agrega_correo_verificado_en_a_sec_usuarios',
        'agrega_datos_editados_en_a_sec_usuarios',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'create_sec_usuario_preferencias_table',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_sec_eliminaciones_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'crea_sec_contactos_referencia',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_flo_dron_fotos_table',
        'agrega_verificacion_de_cliente', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_cuenta_en_espera_a_sol_clientes',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_cal_restricciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['ver_documentos', 'flo_dron_fotos', 'flo_drones', 'prv_operadores', 'prv_proveedores', 'sec_contactos_referencia', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_eliminaciones', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles', 'plt_bitacoras'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** @param  array<string, mixed>  $extra */
function spRegistrar(string $ruta, string $usuario, string $telefono, string $documento, array $extra = []): void
{
    $propios = $ruta === '/api/clientes/registro'
        ? ['documento_tipo' => 'ci', 'documento_numero' => $documento]
        : ['tipo' => 'independiente', 'nombre' => "Drones {$usuario}", 'documento_identidad' => $documento];

    $datos = [
        'email' => "{$usuario}@correo.test",
        ...$propios,
        'nombre' => 'Rosa Condori Vargas', 'username' => $usuario, 'password' => 'Clave1234', 'telefono' => $telefono,
        'nombres' => 'Rosa', 'apellidos' => 'Condori Vargas',
        ...$extra,
    ];

    $ruta === '/api/clientes/registro' ? Autorregistro::cliente($datos) : Autorregistro::proveedor($datos);
}

function spEntrar(string $usuario, string $app): string
{
    $rol = (int) DB::table('sec_roles')->where('name', $app)->value('id');

    return SesionDeApp::token($usuario, UUID_SP_MIS_DATOS, $rol);
}

function spSubirDocumento(string $sujetoTipo, int $sujetoId, string $tipo, string $estado, int $subidoPor): void
{
    DB::table('ver_documentos')->insert([
        'sujeto_tipo' => $sujetoTipo, 'sujeto_id' => $sujetoId, 'tipo' => $tipo,
        'archivo_ref' => "documentos/{$sujetoTipo}-{$sujetoId}-{$tipo}.jpg", 'mime' => 'image/jpeg', 'bytes' => 900,
        'estado' => $estado, 'subido_por' => $subidoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

// --------------------------------------------------------------------------------------------- SiguientePasoDeVerificacion (puro)

it('deriva el siguiente_paso por estado, sin importar los documentos en aprobado', function () {
    expect(SiguientePasoDeVerificacion::de(EstadoAprobacion::Aprobado, [])->value)->toBe('listo')
        ->and(SiguientePasoDeVerificacion::de(EstadoAprobacion::Aprobado, ['selfie'])->value)->toBe('listo')
        ->and(SiguientePasoDeVerificacion::de(EstadoAprobacion::Pendiente, ['selfie'])->value)->toBe('subir_documentos')
        ->and(SiguientePasoDeVerificacion::de(EstadoAprobacion::Pendiente, [])->value)->toBe('en_revision')
        ->and(SiguientePasoDeVerificacion::de(EstadoAprobacion::Rechazado, [])->value)->toBe('corregir')
        ->and(SiguientePasoDeVerificacion::de(EstadoAprobacion::Suspendido, [])->value)->toBe('suspendido')
        ->and(SiguientePasoDeVerificacion::de(EstadoAprobacion::Baja, [])->value)->toBe('baja');
});

// --------------------------------------------------------------------------------------------- documentos_por_subir

it('documentos_por_subir excluye lo que espera revision y conserva lo rechazado; documentos_faltantes no cambia', function () {
    spRegistrar('/api/clientes/registro', 'rosa.subir', '+59170000101', '7845123 SC');
    $clienteId = (int) DB::table('sol_clientes')->where('usuario_id', DB::table('sec_usuarios')->where('username', 'rosa.subir')->value('id'))->value('id');
    $usuarioId = (int) DB::table('sec_usuarios')->where('username', 'rosa.subir')->value('id');
    $sesion = spEntrar('rosa.subir', 'cliente');

    spSubirDocumento('cliente', $clienteId, 'selfie', 'en_revision', $usuarioId);
    spSubirDocumento('cliente', $clienteId, 'cedula_anverso', 'rechazado', $usuarioId);

    $datos = comoDispositivo($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos['documentos_faltantes'])->toBe(['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->and($datos['documentos_por_subir'])->toBe(['cedula_anverso', 'cedula_reverso'])
        ->and($datos['verificacion']['documentos_por_subir'])->toBe(['cedula_anverso', 'cedula_reverso'])
        ->and($datos['siguiente_paso'])->toBe('subir_documentos');

    spSubirDocumento('cliente', $clienteId, 'cedula_reverso', 'en_revision', $usuarioId);
    $datos = comoDispositivo($sesion)->getJson('/api/cuenta/mis-datos')->json('datos');

    expect($datos['documentos_por_subir'])->toBe(['cedula_anverso'])
        ->and($datos['siguiente_paso'])->toBe('subir_documentos');
});

it('el proveedor independiente ve en documentos_por_subir lo que se subio bajo su propio operador (SujetosEquivalentesDeProveedor)', function () {
    spRegistrar('/api/proveedores/registro', 'rosa.indep', '+59170000102', '7845123 SC');
    $usuarioId = (int) DB::table('sec_usuarios')->where('username', 'rosa.indep')->value('id');
    $proveedorId = (int) DB::table('prv_proveedores')->where('usuario_titular_id', $usuarioId)->value('id');
    $operadorId = (int) DB::table('prv_operadores')->where('proveedor_id', $proveedorId)->value('id');
    $sesion = spEntrar('rosa.indep', 'proveedor');

    // Las tres fotos obligatorias, subidas bajo el sujeto `operador` (como hace la app operador).
    spSubirDocumento('operador', $operadorId, 'selfie', 'aprobado', $usuarioId);
    spSubirDocumento('operador', $operadorId, 'cedula_anverso', 'en_revision', $usuarioId);

    $datos = comoDispositivo($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    // Vistas desde el sujeto `proveedor`: selfie ya no falta, cedula_anverso espera revision y no cuenta como «por subir».
    expect($datos['documentos_faltantes'])->toBe(['cedula_anverso', 'cedula_reverso'])
        ->and($datos['documentos_por_subir'])->toBe(['cedula_reverso'])
        ->and($datos['siguiente_paso'])->toBe('subir_documentos');
});

it('siguiente_paso coincide con el estado de la ficha para cliente y proveedor', function (string $ruta, string $app, string $tabla, string $columna) {
    spRegistrar($ruta, 'rosa.estado', '+59170000103', '7845123 SC');
    $usuarioId = (int) DB::table('sec_usuarios')->where('username', 'rosa.estado')->value('id');
    $sesion = spEntrar('rosa.estado', $app);

    // El proveedor independiente necesita un dron propio aprobado, además del estado de la ficha, para llegar a `listo`
    // (ADR 0046, punto 26): con un dron aprobado y su foto, este caso no se mezcla con el de los pasos de dron.
    if ($tabla === 'prv_proveedores') {
        $proveedorId = (int) DB::table('prv_proveedores')->where($columna, $usuarioId)->value('id');
        DB::table('flo_drones')->insert(['dueno_proveedor_id' => $proveedorId, 'operador_proveedor_id' => $proveedorId, 'marca' => 'DJI', 'modelo' => 'T40', 'capacidad_tanque_l' => '40.00', 'estado' => 'aprobado', 'origen' => 'externo', 'created_at' => now(), 'updated_at' => now()]);
        $dronId = (int) DB::table('flo_drones')->where('dueno_proveedor_id', $proveedorId)->value('id');
        DB::table('flo_dron_fotos')->insert(['dron_id' => $dronId, 'archivo' => 'foto.jpg', 'estado' => 'aprobada', 'created_at' => now(), 'updated_at' => now()]);
    }

    DB::table($tabla)->where($columna, $usuarioId)->update(['estado' => 'rechazado', 'motivo_estado' => 'Documento ilegible']);
    expect(comoDispositivo($sesion)->getJson('/api/cuenta/mis-datos')->json('datos.siguiente_paso'))->toBe('corregir');

    DB::table($tabla)->where($columna, $usuarioId)->update(['estado' => 'suspendido']);
    expect(comoDispositivo($sesion)->getJson('/api/cuenta/mis-datos')->json('datos.siguiente_paso'))->toBe('suspendido');

    DB::table($tabla)->where($columna, $usuarioId)->update(['estado' => 'aprobado']);
    expect(comoDispositivo($sesion)->getJson('/api/cuenta/mis-datos')->json('datos.siguiente_paso'))->toBe('listo');
})->with([
    'cliente' => ['/api/clientes/registro', 'cliente', 'sol_clientes', 'usuario_id'],
    'proveedor independiente' => ['/api/proveedores/registro', 'proveedor', 'prv_proveedores', 'usuario_titular_id'],
]);

// --------------------------------------------------------------------------------------------- edición de `empresa`

// --------------------------------------------------------------------------------------------- nombre visible (ADR 0115)

it('al corregir el nombre, la ficha muestra el nuevo', function (string $ruta, string $app, string $tabla, string $columna) {
    spRegistrar($ruta, 'rosa.nombre', '+59170000501', '7845999');
    $sesion = spEntrar('rosa.nombre', $app);

    comoDispositivo($sesion)->patchJson('/api/cuenta/mis-datos', ['nombres' => 'Rosaura', 'apellidos' => 'Condori Paz'])->assertOk();

    $usuarioId = DB::table('sec_usuarios')->where('username', 'rosa.nombre')->value('id');
    expect(DB::table($tabla)->where($columna, $usuarioId)->value('nombre'))->toBe('Rosaura Condori Paz');
})->with([
    'cliente' => ['/api/clientes/registro', 'cliente', 'sol_clientes', 'usuario_id'],
    'operador' => ['/api/proveedores/registro', 'proveedor', 'prv_proveedores', 'usuario_titular_id'],
]);
