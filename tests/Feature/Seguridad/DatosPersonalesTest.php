<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Aplicacion\ResolverSolicitudDeCambioDeDatos;
use App\Dominios\Seguridad\Dominio\Excepciones\CambioDeDatosRechazado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Datos personales (ADR 0088, enmendado por el 0093): edición libre mientras la cuenta no está aprobada y, aprobada, solicitudes
 * de cambio que resuelve un administrador. El celular se edita libre siempre; cada cuenta alcanza solo lo suyo.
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
        'agrega_verificacion_de_cliente', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_cuenta_en_espera_a_sol_clientes',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_cal_restricciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_solicitudes_cambio_datos', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_eliminaciones', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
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

function aprobarParaDatosPersonales(string $usuario): void
{
    $id = (int) DB::table('sec_usuarios')->where('username', $usuario)->value('id');
    $cambios = ['estado' => 'aprobado', 'aprobado_en' => now(), 'updated_at' => now()];
    DB::table('sol_clientes')->where('usuario_id', $id)->update($cambios);
    DB::table('prv_proveedores')->where('usuario_titular_id', $id)->update($cambios);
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

it('una cuenta en revisión ve sus datos con la edición libre y sin solicitud', function (string $app) {
    $sesion = sesionParaDatosPersonales('rosa', '7654321', $app);

    $this->withToken($sesion)->getJson('/api/cuenta/datos')
        ->assertOk()
        ->assertJsonPath('datos.nombres', 'Rosa')
        ->assertJsonPath('datos.documento_identidad.numero', '7654321')
        ->assertJsonPath('cuenta_aprobada', false)
        ->assertJsonPath('datos_incompletos', false)
        ->assertJsonPath('puede_editar', true)
        ->assertJsonPath('puede_editar_telefono', true)
        ->assertJsonPath('edicion_usada_en', null)
        ->assertJsonPath('puede_solicitar', false)
        ->assertJsonPath('solicitud', null);
})->with(['cliente', 'proveedor']);

it('sin aprobar edita todas las veces que quiera, por bloques', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['nombres' => 'Rosa María', 'apellidos' => 'Condori Quispe'])
        ->assertOk()
        ->assertJsonPath('datos.nombre_completo', 'Rosa María Condori Quispe')
        ->assertJsonPath('puede_editar', true);

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['documento_identidad' => ['numero' => '1112223-1A LP'], 'telefono' => '70055544'])
        ->assertOk()
        ->assertJsonPath('datos.documento_identidad.tipo', 'ci')
        ->assertJsonPath('datos.documento_identidad.numero', '1112223-1ALP')
        ->assertJsonPath('datos.telefono', '+59170055544')
        ->assertJsonPath('datos.nombres', 'Rosa María')
        ->assertJsonPath('puede_editar', true);

    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos('9998887'))->assertOk();

    expect(DB::table('sec_personas')->value('documento_numero'))->toBe('9998887')
        ->and(DB::table('sec_usuarios')->whereNotNull('datos_editados_en')->count())->toBe(0);
});

it('editar el nombre por PATCH mis-datos no gasta nada', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['nombres' => 'Rosa María'])->assertOk();
    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['nombres' => 'Otra'])->assertOk();
    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos())->assertOk();
});

it('aprobada, nombres y documento van por solicitud (409 requiere_solicitud) y el celular sigue libre', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');
    aprobarParaDatosPersonales('rosa');

    $this->withToken($sesion)->getJson('/api/cuenta/datos')
        ->assertJsonPath('cuenta_aprobada', true)
        ->assertJsonPath('puede_editar', false)
        ->assertJsonPath('puede_solicitar', true);

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['nombres' => 'Rosa María', 'apellidos' => 'Condori Vargas'])
        ->assertStatus(409)->assertJsonPath('codigo', 'requiere_solicitud');

    // Un valor igual al actual no es un cambio: el bloque con el mismo documento y otro celular pasa.
    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['documento_identidad' => ['tipo' => 'ci', 'numero' => '7654321'], 'telefono' => '70055544'])
        ->assertOk()->assertJsonPath('datos.telefono', '+59170055544');

    expect(DB::table('sec_personas')->value('nombres'))->toBe('Rosa');
});

it('rechaza un documento de otra persona con 422 documento_en_uso', function () {
    sesionParaDatosPersonales('ana', '5550001');
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos('5550001'))
        ->assertStatus(422)->assertJsonPath('codigo', 'documento_en_uso');
});

it('rechaza un celular de otra cuenta del mismo tipo con 422 telefono_en_uso', function () {
    sesionParaDatosPersonales('ana', '5550001');
    $sesion = sesionParaDatosPersonales('rosa', '7654321');
    $celularDeAna = (string) DB::table('sec_usuarios')->where('username', 'ana')->value('telefono');

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['telefono' => $celularDeAna])
        ->assertStatus(422)->assertJsonPath('codigo', 'telefono_en_uso');
});

it('una cuenta sin persona completa sus datos con los tres juntos', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');
    DB::table('sec_usuarios')->where('username', 'rosa')->update(['persona_id' => null]);
    DB::table('sec_personas')->delete();

    $this->withToken($sesion)->getJson('/api/cuenta/datos')
        ->assertJsonPath('datos_incompletos', true)
        ->assertJsonPath('puede_editar', true)
        ->assertJsonPath('datos.nombres', null);

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['nombres' => 'Rosa', 'apellidos' => 'Condori'])
        ->assertStatus(422)->assertJsonPath('codigo', 'datos_incompletos');

    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos())
        ->assertOk()
        ->assertJsonPath('datos_incompletos', false)
        ->assertJsonPath('datos.nombres', 'Rosa María');
});

it('valida la forma de la edición', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->putJson('/api/cuenta/datos', [])
        ->assertStatus(422)->assertJsonValidationErrors(['nombres']);

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['nombres' => 'R', 'documento_identidad' => ['tipo' => 'otro', 'numero' => '1'], 'telefono' => '12'])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['nombres', 'documento_identidad.tipo', 'documento_identidad.numero', 'telefono']);

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['documento_identidad' => ['numero' => 'ABCDEF']])
        ->assertStatus(422)->assertJsonValidationErrors(['documento_identidad.numero']);
});

it('pedir un cambio sin estar aprobada responde 409 edicion_disponible', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Me equivoqué de apellido.', 'datos' => ['apellidos' => 'Quispe']])
        ->assertStatus(409)->assertJsonPath('codigo', 'edicion_disponible');
});

it('aprobada, pide un cambio, una sola pendiente, y un administrador la aprueba', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');
    $this->withToken($sesion)->putJson('/api/cuenta/datos', datosPersonalesNuevos())->assertOk();
    aprobarParaDatosPersonales('rosa');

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
    aprobarParaDatosPersonales('rosa');
    $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Cambié de documento hace poco.', 'datos' => ['documento_identidad' => ['tipo' => 'ci', 'numero' => '7654399']]])->assertCreated();

    app(ResolverSolicitudDeCambioDeDatos::class)->rechazar((int) DB::table('sec_solicitudes_cambio_datos')->value('id'), 1, 'Sube una foto del pasaporte primero.');

    $this->withToken($sesion)->getJson('/api/cuenta/datos')
        ->assertJsonPath('datos.documento_identidad.tipo', 'ci')
        ->assertJsonPath('solicitud.estado', 'rechazada')
        ->assertJsonPath('solicitud.motivo_rechazo', 'Sube una foto del pasaporte primero.')
        ->assertJsonPath('puede_solicitar', true);
});

it('una solicitud sin cambios responde 422 sin_cambios', function () {
    $sesion = sesionParaDatosPersonales('rosa', '7654321');
    aprobarParaDatosPersonales('rosa');

    $this->withToken($sesion)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Quiero revisar mis datos.', 'datos' => ['nombres' => 'Rosa']])
        ->assertStatus(422)->assertJsonPath('codigo', 'sin_cambios');
});

it('cada cuenta ve solo su solicitud', function () {
    $rosa = sesionParaDatosPersonales('rosa', '7654321');
    $ana = sesionParaDatosPersonales('ana', '5550001');
    aprobarParaDatosPersonales('rosa');
    $this->withToken($rosa)->postJson('/api/cuenta/datos/solicitudes', ['motivo' => 'Mi apellido está mal escrito.', 'datos' => ['apellidos' => 'Quisbert']])->assertCreated();

    app('auth')->forgetGuards();
    $this->withToken($ana)->getJson('/api/cuenta/datos')->assertJsonPath('solicitud', null);
});

it('si otra cuenta toma el celular justo antes de guardar, responde 422 telefono_en_uso y no 500', function () {
    sesionParaDatosPersonales('ana', '5550001');
    $sesion = sesionParaDatosPersonales('rosa', '7654321');

    // La carrera: la otra cuenta queda con el número después de la comprobación y antes del guardado.
    SecUser::updating(function (SecUser $cuenta): void {
        if ($cuenta->username === 'rosa' && $cuenta->isDirty('telefono')) {
            DB::table('sec_usuarios')->where('username', 'ana')->update(['telefono' => $cuenta->telefono]);
        }
    });

    $this->withToken($sesion)->putJson('/api/cuenta/datos', ['telefono' => '70055544'])
        ->assertStatus(422)->assertJsonPath('codigo', 'telefono_en_uso')->assertJsonValidationErrors('telefono');
});
