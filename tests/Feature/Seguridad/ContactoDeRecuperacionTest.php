<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Aplicacion\CodigosDeVerificacion;
use App\Dominios\Seguridad\Aplicacion\EliminarMiCuenta;
use App\Dominios\Seguridad\Aplicacion\MaquinaEstados\MaquinaEstadosEliminacion;
use App\Dominios\Seguridad\Aplicacion\RevocarTokensDeCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CorreoDeRespaldoCambiado;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Contactos de recuperación desde el perfil (ADR 0087, paso 4): verificar o cambiar el correo con un código atado a ese
 * correo, y el celular con el ID token de Firebase (verificador falso `prueba:+591...`). Únicos por tipo de cuenta, sin
 * dejar la cuenta sin contacto verificado, y la eliminación confirmada con Firebase.
 */

const UUID_CONTACTO = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    Cache::flush();
    Event::fake([ProveedorRegistrado::class]);
    Notification::fake();
    config([
        'verificacion.modo_desarrollo' => true,
        'verificacion.codigo.intervalo_reenvio_segundos' => 0,
        'verificacion.celular.activo' => true,
        'verificacion.firebase.verificador_falso' => true,
    ]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'agrega_correo_verificado_en_a_sec_usuarios',
        'agrega_datos_editados_en_a_sec_usuarios',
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
        'create_sec_codigos_verificacion_table',
        'create_sec_eliminaciones_table',
        'create_prv_documentos_table',
        'agrega_verificacion_de_cliente',
        'agrega_cuenta_en_espera_a_sol_clientes',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_cal_restricciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_eliminaciones', 'sec_codigos_verificacion', 'sec_usuario_preferencias', 'sec_tokens_dispositivo', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    // Sin participantes: los módulos reales se prueban en sus propias pruebas de eliminación.
    app()->bind(EliminarMiCuenta::class, fn ($app) => new EliminarMiCuenta($app->make(CodigosDeVerificacion::class), $app->make(RevocarTokensDeCuenta::class), $app->make(MaquinaEstadosEliminacion::class), []));

    DB::table('sec_roles')->insert(['name' => 'cliente', 'description' => 'cliente', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    Autorregistro::cliente(['email' => 'luis@correo.test', 'nombre' => 'Luis Antelo', 'username' => 'luis.antelo', 'password' => 'abcd', 'telefono' => '+59170012345']);
});

function cuentaDeLuis(): SecUser
{
    return SecUser::query()->where('username', 'luis.antelo')->firstOrFail();
}

function sesionDeLuis(): string
{
    return SesionDeApp::token('luis.antelo', UUID_CONTACTO);
}

it('verifica un correo nuevo con el código atado a ese correo y avisa al correo verificado anterior', function () {
    cuentaDeLuis()->forceFill(['correo_verificado_en' => now(), 'telefono_verificado_en' => null])->save();
    $token = sesionDeLuis();

    comoDispositivo($token)->postJson('/api/cuenta/correo/verificacion', ['correo' => 'Luis.Nuevo@Correo.test'])
        ->assertStatus(202)->assertJsonPath('destino', 'lu•••@correo.test');

    // El mismo código no sirve para otro correo.
    comoDispositivo($token)->postJson('/api/cuenta/correo/verificacion/confirmar', ['correo' => 'otro@correo.test', 'codigo' => CodigosDeVerificacion::CODIGO_DE_DESARROLLO])
        ->assertStatus(422)->assertJsonPath('codigo', 'codigo_invalido');
    expect(cuentaDeLuis()->email)->toBe('luis@correo.test');

    comoDispositivo($token)->postJson('/api/cuenta/correo/verificacion/confirmar', ['correo' => 'luis.nuevo@correo.test', 'codigo' => CodigosDeVerificacion::CODIGO_DE_DESARROLLO])
        ->assertOk()->assertJsonPath('correo', 'luis.nuevo@correo.test');

    $cuenta = cuentaDeLuis();
    expect($cuenta->email)->toBe('luis.nuevo@correo.test')->and($cuenta->correo_verificado_en)->not->toBeNull();
    Notification::assertSentOnDemand(CorreoDeRespaldoCambiado::class, fn ($n, $canales, $destino) => $destino->routes['mail'] === 'luis@correo.test');
});

it('verifica el correo actual sin avisar a nadie y responde 409 si ya estaba verificado', function () {
    $token = sesionDeLuis();

    comoDispositivo($token)->postJson('/api/cuenta/correo/verificacion', ['correo' => 'luis@correo.test'])->assertStatus(202);
    comoDispositivo($token)->postJson('/api/cuenta/correo/verificacion/confirmar', ['correo' => 'luis@correo.test', 'codigo' => CodigosDeVerificacion::CODIGO_DE_DESARROLLO])->assertOk();

    Notification::assertNotSentTo(new AnonymousNotifiable, CorreoDeRespaldoCambiado::class);
    comoDispositivo($token)->postJson('/api/cuenta/correo/verificacion', ['correo' => 'luis@correo.test'])
        ->assertStatus(409)->assertJsonPath('codigo', 'correo_ya_verificado');
});

it('un correo de otra cuenta del mismo tipo responde 409 sin datos de esa cuenta', function () {
    Autorregistro::cliente(['email' => 'ana@correo.test', 'nombre' => 'Ana Rojas', 'username' => 'ana.rojas', 'password' => 'abcd', 'telefono' => '+59170099999']);
    $token = sesionDeLuis();

    $respuesta = comoDispositivo($token)->postJson('/api/cuenta/correo/verificacion', ['correo' => 'ana@correo.test'])
        ->assertStatus(409)->assertJsonPath('codigo', 'correo_en_uso');
    expect($respuesta->getContent())->not->toContain('Ana')->not->toContain('70099999');
});

it('verifica el celular con el ID token de Firebase y rechaza el de otra cuenta', function () {
    Autorregistro::cliente(['email' => 'ana@correo.test', 'nombre' => 'Ana Rojas', 'username' => 'ana.rojas', 'password' => 'abcd', 'telefono' => '+59170099999']);
    $token = sesionDeLuis();

    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion/firebase', ['firebase_id_token' => 'basura'])
        ->assertStatus(422)->assertJsonPath('codigo', 'firebase_token_invalido');
    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion/firebase', ['firebase_id_token' => 'prueba:+59170099999'])
        ->assertStatus(409)->assertJsonPath('codigo', 'telefono_en_uso');

    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion/firebase', ['firebase_id_token' => 'prueba:+59171112222'])
        ->assertOk()->assertJsonPath('telefono', '+59171112222');

    $cuenta = cuentaDeLuis();
    expect($cuenta->telefono)->toBe('+59171112222')->and($cuenta->telefono_verificado_en)->not->toBeNull();

    comoDispositivo($token)->getJson('/api/auth/sesion')->assertOk()
        ->assertJsonPath('usuario.telefono', '+59171112222')->assertJsonPath('usuario.telefono_verificado', true)
        ->assertJsonPath('usuario.correo', 'luis@correo.test');
});

it('con el acceso por celular apagado la verificación por Firebase responde 503', function () {
    config(['verificacion.celular.activo' => false]);

    comoDispositivo(sesionDeLuis())->postJson('/api/cuenta/telefono/verificacion/firebase', ['firebase_id_token' => 'prueba:+59171112222'])
        ->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
});

it('limita las verificaciones de celular por cuenta', function () {
    $token = sesionDeLuis();
    RateLimiter::for('verificacion-celular-firebase', fn () => Limit::none());

    foreach (range(1, 5) as $i) {
        comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion/firebase', ['firebase_id_token' => 'prueba:+5917111222'.$i])->assertOk();
    }

    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion/firebase', ['firebase_id_token' => 'prueba:+59171112229'])
        ->assertStatus(429)->assertHeader('Retry-After');
});

it('no deja cambiar desde mis datos el correo si es el único contacto verificado', function () {
    cuentaDeLuis()->forceFill(['correo_verificado_en' => now(), 'telefono_verificado_en' => null])->save();

    comoDispositivo(sesionDeLuis())->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => 'otro@correo.test'])
        ->assertStatus(422)->assertJsonPath('codigo', 'ultimo_contacto_verificado');
    expect(cuentaDeLuis()->email)->toBe('luis@correo.test');
});

it('elimina la cuenta confirmando el celular con Firebase', function () {
    $token = sesionDeLuis();

    comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'sms'])
        ->assertStatus(202)->assertJsonPath('modo', 'firebase');

    comoDispositivo($token)->postJson('/api/cuenta/eliminacion', ['firebase_id_token' => 'prueba:+59171112222'])
        ->assertStatus(422)->assertJsonPath('codigo', 'codigo_invalido');
    comoDispositivo($token)->postJson('/api/cuenta/eliminacion', ['firebase_id_token' => 'prueba:+59170012345', 'codigo' => '000000'])
        ->assertStatus(422);

    comoDispositivo($token)->postJson('/api/cuenta/eliminacion', ['firebase_id_token' => 'prueba:+59170012345'])
        ->assertStatus(202)->assertJsonPath('eliminacion.estado', 'solicitada');
});
