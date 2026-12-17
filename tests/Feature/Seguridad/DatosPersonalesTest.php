<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Aplicacion\ResolverSolicitudDeCambioDeDatos;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Datos personales (ADR 0088): una edición única y, después, solicitudes de cambio que aprueba o rechaza un administrador. La
 * cuenta en revisión también edita y pide; cada cuenta alcanza solo lo suyo.
 */

const UUID_DATOS_PERSONALES = '0b8f3c1e-7a2d-4e5f-9c6b-1d2e3f4a5b6c';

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
        'create_sec_solicitudes_cambio_datos_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table',
        'create_flo_drones_table',
        'agrega_verificacion_de_cliente',
        'agrega_cuenta_en_espera_a_sol_clientes',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_cal_restricciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_solicitudes_cambio_datos', 'prv_documentos', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_eliminaciones', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

function sesionParaDatosPersonales(string $usuario, string $documento, string $app = 'cliente'): string
{
    $datos = [
        'email' => "{$usuario}@correo.test",
        'nombre' => 'Rosa Condori Vargas', 'username' => $usuario, 'password' => 'Clave1234', 'telefono' => '+5917'.substr((string) (1000000 + abs(crc32($usuario))), 0, 7),
        'nombres' => 'Rosa', 'apellidos' => 'Condori Vargas',
    ];

    $app === 'cliente'
        ? Autorregistro::cliente([...$datos, 'tipo' => 'persona', 'documento_tipo' => 'ci', 'documento_numero' => $documento])
        : Autorregistro::proveedor([...$datos, 'tipo' => 'independiente', 'razon_social' => "Drones {$usuario}", 'documento_fiscal' => (string) (1000000 + abs(crc32($usuario)) % 8000000), 'documento_identidad' => $documento]);

    return SesionDeApp::token($usuario, UUID_DATOS_PERSONALES, (int) DB::table('sec_roles')->where('name', $app)->value('id'));
}

/** @return array<string, mixed> */
function datosPersonalesNuevos(string $numero = '1112223'): array
{
    return ['nombres' => 'Rosa María', 'apellidos' => 'Condori Quispe', 'documento_identidad' => ['tipo' => 'ci', 'numero' => $numero]];
}

it('sin token responde 401', function () {
    $this->getJson('/api/cuenta/datos')->assertStatus(401);
    $this->putJson('/api/cuenta/datos', datosPersonalesNuevos())->assertStatus(401);
    $this->postJson('/api/cuenta/datos/solicitudes', [])->assertStatus(401);
});

it('una cuenta en revisión ve sus datos con la edición disponible y sin solicitud', function (string $app) {
    $sesion = sesionParaDatosPersonales('rosa', '7654321', $app);

    $this->withToken($sesion)->getJson('/api/cuenta/datos')
        ->assertOk()
        ->assertJsonPath('datos.nombres', 'Rosa')
        ->assertJsonPath('datos.documento_identidad.numero', '7654321')
        ->assertJsonPath('puede_editar', true)
        ->assertJsonPath('edicion_usada_en', null)
        ->assertJsonPath('puede_solicitar', false)
        ->assertJsonPath('solicitud', null);
})->with(['cliente', 'proveedor']);

it('edita una sola vez y la segunda responde 409 edicion_agotada', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos())
        ->assertOk()
        ->assertJsonPath('datos.nombres', 'Rosa María')
        ->assertJsonPath('datos.nombre_completo', 'Rosa María Condori Quispe')
        ->assertJsonPath('datos.documento_identidad.numero', '1112223')
        ->assertJsonPath('puede_editar', false)
        ->assertJsonPath('puede_solicitar', true);

    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos('9998887'))
        ->assertStatus(409)
        ->assertJsonPath('codigo', 'edicion_agotada');

    expect(DB::table('sec_personas')->value('documento_numero'))->toBe('1112223');
});

it('editar el nombre por PATCH mis-datos también gasta la edición única', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['nombres' => 'Rosa María'])->assertOk();
    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['nombres' => 'Otra'])
        ->assertStatus(422)->assertJsonPath('codigo', 'edicion_agotada');
    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos())->assertStatus(409);
});

it('rechaza un documento de otra persona con 422 documento_en_uso sin gastar la edición', function () {
    sesionParaDatosPersonales('ana', '5550001');
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos('5550001'))
        ->assertStatus(422)->assertJsonPath('codigo', 'documento_en_uso');
    $this->withToken($sesion)->getJson('/api/cuenta/datos')->assertJsonPath('puede_editar', true);
});

it('valida la forma de la edición', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['nombres' => 'R', 'documento_identidad' => ['tipo' => 'otro', 'numero' => '1']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nombres', 'apellidos', 'documento_identidad.tipo', 'documento_identidad.numero']);
});

it('pedir un cambio antes de usar la edición responde 409 edicion_disponible', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Me equivoqué de apellido.', 'datos' => ['apellidos' => 'Quispe']])
        ->assertStatus(409)->assertJsonPath('codigo', 'edicion_disponible');
});

it('después de la edición pide un cambio, una sola pendiente, y un administrador la aprueba', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');
    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos())->assertOk();

    $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Mi apellido está mal escrito.', 'datos' => ['nombres' => 'Rosa María', 'apellidos' => 'Condori Quisbert']])
        ->assertCreated()
        ->assertJsonPath('solicitud.estado', 'pendiente')
        ->assertJsonPath('solicitud.datos_anteriores', ['apellidos' => 'Condori Quispe'])
        ->assertJsonPath('solicitud.datos_propuestos', ['apellidos' => 'Condori Quisbert']);

    $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Otro cambio más que quiero.', 'datos' => ['nombres' => 'Rosa']])
        ->assertStatus(409)->assertJsonPath('codigo', 'solicitud_abierta');

    $this->withToken($sesion)->getJson('/api/cuenta/datos')
        ->assertJsonPath('puede_solicitar', false)
        ->assertJsonPath('solicitud.estado', 'pendiente');

    $id = (int) DB::table('sec_solicitudes_cambio_datos')->value('id');
    app(ResolverSolicitudDeCambioDeDatos::class)->aprobar($id, 1);

    $this->withToken($sesion)->getJson('/api/cuenta/datos')
        ->assertJsonPath('datos.apellidos', 'Condori Quisbert')
        ->assertJsonPath('puede_editar', false)
        ->assertJsonPath('puede_solicitar', true)
        ->assertJsonPath('solicitud.estado', 'aprobada');

    expect(fn () => app(ResolverSolicitudDeCambioDeDatos::class)->rechazar($id, 1, 'Tarde.'))->toThrow(CambioDeDatosRechazado::class);
});

it('rechazada, la persona ve el motivo y los datos no cambian', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');
    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos())->assertOk();
    $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Cambié de documento hace poco.', 'datos' => ['documento_identidad' => ['tipo' => 'pasaporte', 'numero' => 'AB12345']]])->assertCreated();

    app(ResolverSolicitudDeCambioDeDatos::class)->rechazar((int) DB::table('sec_solicitudes_cambio_datos')->value('id'), 1, 'Sube una foto del pasaporte primero.');

    $this->withToken($sesion)->getJson('/api/cuenta/datos')
        ->assertJsonPath('datos.documento_identidad.tipo', 'ci')
        ->assertJsonPath('solicitud.estado', 'rechazada')
        ->assertJsonPath('solicitud.motivo_rechazo', 'Sube una foto del pasaporte primero.')
        ->assertJsonPath('puede_solicitar', true);
});

it('una solicitud sin cambios responde 422 sin_cambios', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');
    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos())->assertOk();

    $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Quiero revisar mis datos.', 'datos' => ['nombres' => 'Rosa María']])
        ->assertStatus(422)->assertJsonPath('codigo', 'sin_cambios');
});

it('cada cuenta ve solo su solicitud', function () {
    $rosa = sesionParaDatosPersonales('rosa', '7654321');
    $ana = sesionParaDatosPersonales('ana', '5550001');
    $this->withToken($rosa)->putJson('/api/cuenta/datos', datosPersonalesNuevos())->assertOk();
    $this->withToken($rosa)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Mi apellido está mal escrito.', 'datos' => ['apellidos' => 'Quisbert']])->assertCreated();

    app('auth')->forgetGuards();
    $this->withToken($ana)->getJson('/api/cuenta/datos')->assertJsonPath('solicitud', null);
});
