<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Códigos de un solo uso con la sesión iniciada y verificación del teléfono (ADR 0046, puntos 27 a 31). La recuperación
 * del acceso, el cambio de contraseña y el bloqueo del login se retiraron con la etapa 3 del ADR 0082. El canal de WhatsApp se prueba con un adaptador de mentira que
 * guarda lo que se le pidió enviar: no hay proveedor real.
 */

/** Adaptador de WhatsApp de mentira: recuerda el último código en lugar de enviarlo. */
final class EnviadorDePrueba implements EnviadorDeCodigo
{
    /** @var list<array{canal: string, destino: string, codigo: string}> */
    public static array $enviados = [];

    public function disponible(CanalDeCodigo $canal): bool
    {
        return true;
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        self::$enviados[] = ['canal' => $destino->canal->value, 'destino' => $destino->valor, 'codigo' => $codigo];
    }
}

const UUID_UNO = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';
const UUID_DOS = '7a2e1b3f-2a45-4d0a-8b9c-3c8d2e6f1a42';

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    RateLimiter::for('codigos-publicos', fn () => Limit::none());
    Cache::flush();
    Event::fake([ProveedorRegistrado::class]);
    Notification::fake();
    EnviadorDePrueba::$enviados = [];
    config(['verificacion.modo_desarrollo' => false, 'verificacion.codigo.intervalo_reenvio_segundos' => 0, 'verificacion.canales.whatsapp.adaptador' => null, 'verificacion.canales.sms.adaptador' => null]);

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
        'create_sec_codigos_verificacion_table',
        'create_sec_eliminaciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_codigos_verificacion', 'sec_usuario_preferencias', 'sec_tokens_dispositivo', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** @param  array<string, mixed>  $cambios */
function registrarCliente(string $username = 'luis.antelo', string $telefono = '70012345', string $password = 'abcd', array $cambios = []): void
{
    Autorregistro::cliente(['email' => "{$username}@correo.test", 'nombre' => 'Luis Antelo', 'username' => $username, 'password' => $password, 'telefono' => '+591'.$telefono, ...$cambios]);
}

function entrarComo(string $username, string $password, string $uuid = UUID_UNO): string
{
    return SesionDeApp::token($username, $uuid);
}

function usarWhatsapp(): void
{
    config(['verificacion.canales.whatsapp.adaptador' => EnviadorDePrueba::class]);
}

// --- Códigos con la sesión iniciada (ADR 0082, etapa 3: sin contraseña ni recuperación del acceso) -----------------

it('sin correo de respaldo el código por correo responde sin_destino', function () {
    registrarCliente();
    $token = entrarComo('luis.antelo', 'abcd');
    DB::table('sec_usuarios')->where('username', 'luis.antelo')->update(['email' => null]);

    comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'correo'])->assertStatus(422)->assertJsonPath('codigo', 'sin_destino');
});

// --- Verificar el teléfono ----------------------------------------------------------------------------

it('verifica el teléfono con un código por WhatsApp', function () {
    registrarCliente();
    usarWhatsapp();
    $token = entrarComo('luis.antelo', 'abcd');

    comoDispositivo($token)->getJson('/api/auth/sesion')->assertJsonPath('usuario.telefono_verificado', false);
    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion', ['canal' => 'whatsapp'])->assertStatus(202);
    $codigo = EnviadorDePrueba::$enviados[0]['codigo'];
    expect(EnviadorDePrueba::$enviados[0]['destino'])->toBe('+59170012345');

    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion/confirmar', ['codigo' => $codigo])
        ->assertOk()->assertJsonStructure(['message', 'telefono_verificado_en']);

    expect(DB::table('sec_usuarios')->where('username', 'luis.antelo')->value('telefono_verificado_en'))->not->toBeNull();
    comoDispositivo($token)->getJson('/api/auth/sesion')->assertJsonPath('usuario.telefono_verificado', true);
    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion', ['canal' => 'whatsapp'])->assertStatus(409)->assertJsonPath('codigo', 'telefono_ya_verificado');
});

it('el teléfono no se verifica por correo y WhatsApp sin adaptador responde 503', function () {
    registrarCliente();
    $token = entrarComo('luis.antelo', 'abcd');

    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion', ['canal' => 'correo'])->assertStatus(422);
    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion', ['canal' => 'whatsapp'])->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
});

// --- Retry-After en todo 429 de frecuencia o de cupo ----------------------------------------------------

/** El `Retry-After` de una respuesta 429: un entero positivo en segundos. */
function segundosDeEspera(TestResponse $respuesta): int
{
    $espera = $respuesta->headers->get('Retry-After');

    expect($espera)->not->toBeNull()->and(ctype_digit((string) $espera))->toBeTrue();
    expect((int) $espera)->toBeGreaterThan(0);

    return (int) $espera;
}

it('con la sesión iniciada, el cupo agotado de códigos responde 429 con Retry-After de lo que falta de la ventana', function (string $ruta) {
    registrarCliente();
    usarWhatsapp();
    $token = entrarComo('luis.antelo', 'abcd');

    foreach (range(1, 3) as $_) {
        comoDispositivo($token)->postJson($ruta, ['canal' => 'whatsapp'])->assertStatus(202);
        $this->travel(1)->minutes();
    }

    $respuesta = comoDispositivo($token)->postJson($ruta, ['canal' => 'whatsapp'])->assertStatus(429)->assertJsonPath('codigo', 'demasiados_codigos');
    $espera = segundosDeEspera($respuesta);

    // El primer código se pidió hace 3 minutos: el cupo vuelve a la hora de ese primero.
    expect($espera)->toBeGreaterThan(3300)->toBeLessThanOrEqual(3420);
    expect(EnviadorDePrueba::$enviados)->toHaveCount(3);

    $this->travel($espera + 1)->seconds();
    comoDispositivo($token)->postJson($ruta, ['canal' => 'whatsapp'])->assertStatus(202);
})->with(['/api/cuenta/eliminacion/codigo']);

it('el cupo por día agota el Retry-After hasta que sale el código más viejo del día', function () {
    registrarCliente();
    usarWhatsapp();
    config(['verificacion.codigo.envios_por_hora' => 100]);
    $token = entrarComo('luis.antelo', 'abcd');

    foreach (range(1, 10) as $_) {
        comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'whatsapp'])->assertStatus(202);
        $this->travel(1)->hours();
    }

    $this->travelBack();
    $respuesta = comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'whatsapp'])->assertStatus(429);

    expect(segundosDeEspera($respuesta))->toBeLessThanOrEqual(86400);
});

it('entre dos códigos por el mismo canal pasan 30 segundos: antes responde 429 con Retry-After, y otro canal no se bloquea', function () {
    registrarCliente();
    usarWhatsapp();
    config(['verificacion.codigo.intervalo_reenvio_segundos' => 30]);
    $token = entrarComo('luis.antelo', 'abcd');

    comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'whatsapp'])->assertStatus(202);
    $this->travel(10)->seconds();

    $respuesta = comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'whatsapp'])
        ->assertStatus(429)->assertJsonPath('codigo', 'reenvio_demasiado_pronto');
    expect(segundosDeEspera($respuesta))->toBeGreaterThanOrEqual(19)->toBeLessThanOrEqual(20);
    expect(EnviadorDePrueba::$enviados)->toHaveCount(1);

    comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'correo'])->assertStatus(202);

    $this->travel(21)->seconds();
    comoDispositivo($token)->postJson('/api/cuenta/eliminacion/codigo', ['canal' => 'whatsapp'])->assertStatus(202);
});

it('la verificación del teléfono también responde 429 con Retry-After al reenviar antes de tiempo', function () {
    registrarCliente();
    usarWhatsapp();
    config(['verificacion.codigo.intervalo_reenvio_segundos' => 30]);
    $token = entrarComo('luis.antelo', 'abcd');

    comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion', ['canal' => 'whatsapp'])->assertStatus(202);
    $respuesta = comoDispositivo($token)->postJson('/api/cuenta/telefono/verificacion', ['canal' => 'whatsapp'])->assertStatus(429);

    expect(segundosDeEspera($respuesta))->toBeLessThanOrEqual(30);
});
