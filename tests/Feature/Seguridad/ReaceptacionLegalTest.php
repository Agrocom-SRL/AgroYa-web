<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * Re-aceptación de los documentos legales (ADR 0077): la sesión trae `legal_pendiente` con lo que la cuenta no aceptó en su
 * versión vigente y `POST /api/cuenta/aceptaciones` guarda la constancia. Las cuentas sin aceptaciones (altas de la oficina,
 * operadores de empresa) lo reciben con los dos documentos.
 */

const UUID_LEGAL = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    Cache::flush();
    Event::fake([ProveedorRegistrado::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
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
        'create_sec_usuario_preferencias_table',
        'create_sec_eliminaciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_usuario_preferencias', 'sec_tokens_dispositivo', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    DB::table('sec_roles')->insert(['name' => 'cliente', 'description' => 'cliente', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);

    $this->postJson('/api/clientes/registro', [...Autorregistro::campos('luis.antelo@correo.test'), 'tipo' => 'persona', 'nombre' => 'Luis Antelo', 'username' => 'luis.antelo', 'password' => 'abcd', 'telefono' => '70012345'])->assertCreated();
});

function entrarLegal(): string
{
    return test()->postJson('/api/auth/token', ['username' => 'luis.antelo', 'password' => 'abcd', 'uuid_dispositivo' => UUID_LEGAL, 'app' => 'cliente'])->assertCreated()->json('token');
}

it('una cuenta al día recibe legal_pendiente nulo', function () {
    $respuesta = test()->postJson('/api/auth/token', ['username' => 'luis.antelo', 'password' => 'abcd', 'uuid_dispositivo' => UUID_LEGAL, 'app' => 'cliente'])->assertCreated();

    expect($respuesta->json())->toHaveKey('legal_pendiente')
        ->and($respuesta->json('legal_pendiente'))->toBeNull();
});

it('al subir la versión de los términos queda pendiente solo ese documento', function () {
    $token = entrarLegal();
    config(['legal.documentos.terminos.version' => '2099-1', 'legal.urls.terminos' => 'https://drones.agrocom.com.bo/terminos']);

    $sesion = comoDispositivo($token)->getJson('/api/auth/sesion')->assertOk();

    expect($sesion->json('legal_pendiente'))->toBe(['terminos' => ['version' => '2099-1', 'url' => 'https://drones.agrocom.com.bo/terminos']]);
});

it('una cuenta sin ninguna aceptación recibe los dos documentos pendientes', function () {
    $token = entrarLegal();
    DB::table('sec_aceptaciones')->delete();

    $pendiente = comoDispositivo($token)->postJson('/api/auth/renovar')->assertCreated()->json('legal_pendiente');

    expect(array_keys($pendiente))->toBe(['terminos', 'privacidad'])
        ->and($pendiente['terminos']['version'])->toBe(config('legal.documentos.terminos.version'));
});

it('aceptar las versiones vigentes guarda la constancia y deja la cuenta al día', function () {
    $token = entrarLegal();
    DB::table('sec_aceptaciones')->delete();

    comoDispositivo($token)->postJson('/api/cuenta/aceptaciones', [
        'terminos_version' => config('legal.documentos.terminos.version'),
        'privacidad_version' => config('legal.documentos.privacidad.version'),
    ])->assertOk()->assertExactJson(['legal_pendiente' => null]);

    expect(DB::table('sec_aceptaciones')->count())->toBe(2)
        ->and(DB::table('sec_aceptaciones')->where('documento', 'terminos')->value('app'))->toBe('cliente')
        ->and(DB::table('sec_aceptaciones')->where('documento', 'terminos')->value('uuid_dispositivo'))->toBe(UUID_LEGAL);

    comoDispositivo($token)->getJson('/api/auth/sesion')->assertOk()->assertJsonPath('legal_pendiente', null);

    // Repetirlo no duplica la constancia.
    comoDispositivo($token)->postJson('/api/cuenta/aceptaciones', [
        'terminos_version' => config('legal.documentos.terminos.version'),
        'privacidad_version' => config('legal.documentos.privacidad.version'),
    ])->assertOk();
    expect(DB::table('sec_aceptaciones')->count())->toBe(2);
});

it('una versión desactualizada responde 422 version_legal_desactualizada y no guarda nada', function () {
    $token = entrarLegal();
    DB::table('sec_aceptaciones')->delete();

    comoDispositivo($token)->postJson('/api/cuenta/aceptaciones', [
        'terminos_version' => '2000-1',
        'privacidad_version' => config('legal.documentos.privacidad.version'),
    ])->assertStatus(422)
        ->assertJsonPath('codigo', 'version_legal_desactualizada')
        ->assertJsonStructure(['errors' => ['terminos_version'], 'vigentes' => ['terminos', 'privacidad', 'edad_minima']]);

    expect(DB::table('sec_aceptaciones')->count())->toBe(0);
});

it('aceptar exige sesión y las dos versiones', function () {
    test()->postJson('/api/cuenta/aceptaciones', [])->assertStatus(401);

    comoDispositivo(entrarLegal())->postJson('/api/cuenta/aceptaciones', ['terminos_version' => '2026-6'])->assertStatus(422)->assertJsonValidationErrors('privacidad_version');
});
