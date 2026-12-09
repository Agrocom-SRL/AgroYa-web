<?php

use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;

/*
 * `POST /api/notificaciones/leidas`: marca todos los avisos sin leer de la cuenta (o de un canal) en una llamada,
 * es idempotente y nunca toca los de otra cuenta.
 */

const MARCAR_DISPOSITIVO = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f32';

beforeEach(function () {
    app()->setLocale('es');
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_notificaciones_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
    ]);

    foreach (['ntf_notificaciones', 'sec_tokens_dispositivo', 'sec_usuario_roles', 'sec_roles', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('sec_roles')->insert(['name' => 'cliente', 'description' => 'Cliente', 'ambito' => 'app', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);

    $this->ana = marcarCuenta('ana');
    $this->otra = marcarCuenta('otra');

    marcarAviso($this->ana->id, 'oferta_recibida', 'a1');
    marcarAviso($this->ana->id, 'mensaje_nuevo', 'a2');
    marcarAviso($this->ana->id, 'sujeto_aprobado', 'a3');
    marcarAviso($this->ana->id, 'oferta_recibida', 'a4', leida: true);
    marcarAviso($this->otra->id, 'oferta_recibida', 'b1');
});

function marcarCuenta(string $nombre): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($nombre), 'username' => $nombre, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => 'cliente', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', 'cliente')->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora]);

    return SecUser::query()->findOrFail($id);
}

function marcarAviso(int $usuario, string $tipo, string $clave, bool $leida = false): void
{
    $ahora = now();
    DB::table('ntf_notificaciones')->insert([
        'usuario_id' => $usuario, 'tipo' => $tipo, 'clave_evento' => $clave, 'recurso_tipo' => 'solicitud', 'recurso_id' => 1,
        'leida_en' => $leida ? $ahora : null, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

function marcarComo(SecUser $cuenta): mixed
{
    return comoDispositivo((string) app(EmitirTokenDispositivo::class)->ejecutar($cuenta, MARCAR_DISPOSITIVO)->tokenPlano);
}

test('marca todas las propias y deja intactas las de otra cuenta', function () {
    marcarComo($this->ana)->postJson('/api/notificaciones/leidas')
        ->assertOk()->assertExactJson(['marcadas' => 3, 'sin_leer' => 0]);

    expect(DB::table('ntf_notificaciones')->where('usuario_id', $this->ana->id)->whereNull('leida_en')->count())->toBe(0)
        ->and(DB::table('ntf_notificaciones')->where('usuario_id', $this->otra->id)->whereNull('leida_en')->count())->toBe(1);
});

test('es idempotente: la segunda llamada marca 0', function () {
    marcarComo($this->ana)->postJson('/api/notificaciones/leidas')->assertOk();

    marcarComo($this->ana)->postJson('/api/notificaciones/leidas')
        ->assertOk()->assertExactJson(['marcadas' => 0, 'sin_leer' => 0]);
});

test('con canal marca solo ese canal', function () {
    marcarComo($this->ana)->postJson('/api/notificaciones/leidas', ['canal' => 'ofertas'])
        ->assertOk()->assertExactJson(['marcadas' => 1, 'sin_leer' => 2]);

    marcarComo($this->ana)->postJson('/api/notificaciones/leidas', ['canal' => 'cuenta'])
        ->assertOk()->assertExactJson(['marcadas' => 1, 'sin_leer' => 1]);
});

test('un canal inválido responde 422', function () {
    marcarComo($this->ana)->postJson('/api/notificaciones/leidas', ['canal' => 'inexistente'])
        ->assertStatus(422)->assertJsonValidationErrors('canal');
});

test('sin token responde 401', function () {
    $this->postJson('/api/notificaciones/leidas')->assertUnauthorized();
});

test('sin_leer coincide con no_leidas del listado', function () {
    app()->instance(LecturaContextoSolicitudes::class, new class implements LecturaContextoSolicitudes
    {
        public function porIds(array $ids): array
        {
            return [];
        }

        public function conteoPorEstado(): array
        {
            return [];
        }
    });

    $respuesta = marcarComo($this->ana)->postJson('/api/notificaciones/leidas', ['canal' => 'mensajes'])->assertOk();

    marcarComo($this->ana)->getJson('/api/notificaciones')
        ->assertOk()->assertJsonPath('no_leidas', $respuesta->json('sin_leer'));
});
