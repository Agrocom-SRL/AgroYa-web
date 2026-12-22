<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Retiro de la aceptación de términos y privacidad por cuenta (decisión del dueño, 2026-12-22, enmienda al ADR 0077):
 * `legal_pendiente` siempre viaja en null en la sesión y `POST /api/cuenta/aceptaciones` no guarda nada, para no
 * romper una app instalada que todavía la llame.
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

    Autorregistro::cliente(['email' => 'luis.antelo@correo.test', 'nombre' => 'Luis Antelo', 'username' => 'luis.antelo', 'password' => 'abcd', 'telefono' => '+59170012345']);
});

function entrarLegal(): string
{
    return SesionDeApp::token('luis.antelo', UUID_LEGAL);
}

it('la sesión siempre trae legal_pendiente en null', function () {
    $respuesta = test()->getJson('/api/auth/sesion', ['Authorization' => 'Bearer '.entrarLegal()])->assertOk();

    expect($respuesta->json())->toHaveKey('legal_pendiente')
        ->and($respuesta->json('legal_pendiente'))->toBeNull();
});

it('subir la versión de los términos no genera ningún pendiente', function () {
    $token = entrarLegal();
    config(['legal.documentos.terminos.version' => '2099-1', 'legal.urls.terminos' => 'https://agroya.com.bo/terminos']);

    $sesion = comoDispositivo($token)->getJson('/api/auth/sesion')->assertOk();

    expect($sesion->json('legal_pendiente'))->toBeNull();
});

it('renovar sigue sin pendientes aunque la cuenta no tenga ninguna aceptación guardada', function () {
    $token = entrarLegal();
    DB::table('sec_aceptaciones')->delete();

    $respuesta = comoDispositivo($token)->postJson('/api/auth/renovar')->assertCreated();

    expect($respuesta->json('legal_pendiente'))->toBeNull();
});

it('POST /api/cuenta/aceptaciones no guarda nada y responde legal_pendiente nulo', function () {
    $token = entrarLegal();
    DB::table('sec_aceptaciones')->delete();

    comoDispositivo($token)->postJson('/api/cuenta/aceptaciones', [
        'terminos_version' => config('legal.documentos.terminos.version'),
        'privacidad_version' => config('legal.documentos.privacidad.version'),
    ])->assertOk()->assertExactJson(['legal_pendiente' => null]);

    expect(DB::table('sec_aceptaciones')->count())->toBe(0);

    comoDispositivo($token)->getJson('/api/auth/sesion')->assertOk()->assertJsonPath('legal_pendiente', null);
});

it('una versión desactualizada tampoco guarda nada ni es un error', function () {
    $token = entrarLegal();
    DB::table('sec_aceptaciones')->delete();

    comoDispositivo($token)->postJson('/api/cuenta/aceptaciones', [
        'terminos_version' => '2000-1',
        'privacidad_version' => config('legal.documentos.privacidad.version'),
    ])->assertOk()->assertExactJson(['legal_pendiente' => null]);

    expect(DB::table('sec_aceptaciones')->count())->toBe(0);
});

it('aceptar exige sesión pero no exige ninguna de las dos versiones', function () {
    test()->postJson('/api/cuenta/aceptaciones', [])->assertStatus(401);

    comoDispositivo(entrarLegal())->postJson('/api/cuenta/aceptaciones', [])->assertOk()->assertExactJson(['legal_pendiente' => null]);
});
