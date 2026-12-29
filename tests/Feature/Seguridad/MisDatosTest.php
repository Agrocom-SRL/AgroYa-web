<?php

use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CorreoDeRespaldoCambiado;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * «Mis datos» (`GET /api/cuenta/mis-datos`): lo que la cuenta con sesión declaró al registrarse y el estado de su ficha, contra el
 * esquema y las rutas reales. Solo datos propios; nunca selfie, imágenes de documentos, token ni datos de otras personas.
 */

const UUID_MIS_DATOS = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';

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
        'create_sol_cliente_contactos_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'agrega_verificacion_de_cliente', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_cuenta_en_espera_a_sol_clientes',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_cal_restricciones_table',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['ver_documentos', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_eliminaciones', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** @param  array<string, mixed>  $extra */
function registrarParaMisDatos(string $ruta, string $usuario, string $telefono, string $documento, array $extra = []): void
{
    $propios = $ruta === '/api/clientes/registro'
        ? ['tipo' => 'persona', 'documento_tipo' => 'ci', 'documento_numero' => $documento]
        : ['tipo' => 'independiente', 'razon_social' => "Drones {$usuario}", 'documento_fiscal' => (string) (1000000 + abs(crc32($usuario)) % 8000000), 'documento_identidad' => $documento];

    $datos = [
        'email' => "{$usuario}@correo.test",
        ...$propios,
        'nombre' => 'Rosa Condori Vargas', 'username' => $usuario, 'password' => 'Clave1234', 'telefono' => $telefono,
        'nombres' => 'Rosa', 'apellidos' => 'Condori Vargas',
        ...$extra,
    ];

    // El registro público con usuario y contraseña se retiró (ADR 0082, etapa 3): la cuenta se crea con el caso de uso.
    $ruta === '/api/clientes/registro' ? Autorregistro::cliente($datos) : Autorregistro::proveedor($datos);
}

function entrarParaMisDatos(string $usuario, string $app): string
{
    // El titular independiente lleva dos roles de app (transitorio): se elige el de su app.
    $rol = (int) DB::table('sec_roles')->where('name', $app)->value('id');

    return SesionDeApp::token($usuario, UUID_MIS_DATOS, $rol);
}

it('rechaza sin token con 401', function () {
    $this->getJson('/api/cuenta/mis-datos')->assertStatus(401);
});

it('el cliente ve sus propios datos aunque su cuenta no esté aprobada', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.cliente', '+59170000001', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.cliente', 'cliente');

    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos['tipo_cuenta'])->toBe('cliente')
        ->and($datos['username'])->toBe('rosa.cliente')
        ->and($datos['nombres'])->toBe('Rosa')
        ->and($datos['apellidos'])->toBe('Condori Vargas')
        ->and($datos['documento_identidad'])->toBe(['tipo' => 'ci', 'numero' => '7845123SC'])
        ->and($datos['telefono'])->toBe('+59170000001')
        ->and($datos['correo_respaldo'])->toBe('rosa.cliente@correo.test')
        ->and($datos['registrado_en'])->not->toBeNull()
        ->and($datos['aprobacion'])->toBe(['estado' => 'pendiente', 'motivo' => null, 'aprobado_en' => null])
        ->and($datos['verificacion']['documentos_faltantes'])->toBe(['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->and($datos['cliente']['tipo'])->toBe('persona')
        ->and($datos['proveedor'])->toBeNull();
});

it('el proveedor ve sus propios datos y no los de otra cuenta', function () {
    registrarParaMisDatos('/api/proveedores/registro', 'rosa.pro', '+59170000002', '7845123 SC');
    registrarParaMisDatos('/api/clientes/registro', 'otro.cliente', '+59170000003', '1234567', ['nombres' => 'Otro', 'apellidos' => 'Distinto', 'nombre' => 'Otro Distinto']);
    $sesion = entrarParaMisDatos('rosa.pro', 'proveedor');

    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos['tipo_cuenta'])->toBe('proveedor')
        ->and($datos['nombres'])->toBe('Rosa')
        ->and($datos['documento_identidad']['numero'])->toBe('7845123SC')
        ->and($datos['telefono'])->toBe('+59170000002')
        ->and($datos['aprobacion']['estado'])->toBe('pendiente')
        ->and($datos['proveedor']['rol'])->toBe('titular')
        ->and($datos['proveedor']['razon_social'])->toBe('Drones rosa.pro')
        ->and($datos['proveedor']['documento_fiscal'])->not->toBeNull()
        ->and($datos['cliente'])->toBeNull()
        ->and(json_encode($datos))->not->toContain('Distinto')->not->toContain('1234567');
});

it('no entrega selfie, imágenes de documentos ni token', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.cliente', '+59170000001', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.cliente', 'cliente');

    $cuerpo = json_encode($this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json());

    foreach (['selfie_url', 'foto_url', 'archivo', 'ruta', 'imagen', 'token', 'password'] as $clave) {
        expect($cuerpo)->not->toContain("\"{$clave}\"");
    }
});

it('un operador de empresa ve sus datos personales y su empresa, no los de otros operadores ni su documento fiscal', function () {
    registrarParaMisDatos('/api/proveedores/registro', 'empresa.titular', '+59170000010', '1111111', ['tipo' => 'tercero', 'razon_social' => 'Fumigaciones SRL', 'nombres' => 'Titular', 'apellidos' => 'Empresa', 'nombre' => 'Titular Empresa']);
    registrarParaMisDatos('/api/proveedores/registro', 'operador.uno', '+59170000011', '2222222', ['nombres' => 'Uno', 'apellidos' => 'Piloto', 'nombre' => 'Uno Piloto']);
    registrarParaMisDatos('/api/proveedores/registro', 'operador.dos', '+59170000012', '3333333', ['nombres' => 'Dos', 'apellidos' => 'Ayudante', 'nombre' => 'Dos Ayudante']);

    $empresa = (int) DB::table('prv_proveedores')->where('razon_social', 'Fumigaciones SRL')->value('id');
    foreach (['operador.uno', 'operador.dos'] as $usuario) {
        $id = (int) DB::table('sec_usuarios')->where('username', $usuario)->value('id');
        DB::table('prv_operadores')->where('usuario_id', $id)->delete();
        DB::table('prv_proveedores')->where('usuario_titular_id', $id)->delete();
        DB::table('prv_operadores')->insert(['proveedor_id' => $empresa, 'usuario_id' => $id, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now()]);
    }
    $sesion = entrarParaMisDatos('operador.uno', 'proveedor');

    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos['nombres'])->toBe('Uno')
        ->and($datos['apellidos'])->toBe('Piloto')
        ->and($datos['documento_identidad']['numero'])->toBe('2222222')
        ->and($datos['proveedor']['rol'])->toBe('operador')
        ->and($datos['proveedor']['razon_social'])->toBe('Fumigaciones SRL')
        ->and($datos['proveedor']['documento_fiscal'])->toBeNull()
        ->and($datos['aprobacion']['estado'])->toBe('pendiente')
        ->and(json_encode($datos))->not->toContain('Ayudante')->not->toContain('3333333')->not->toContain('Titular')->not->toContain('1111111');
});

// ------------------------------------------------------------------------------------------------ edición (PATCH)

function aprobarParaMisDatos(string $usuario, string $tipo): void
{
    $id = (int) DB::table('sec_usuarios')->where('username', $usuario)->value('id');
    $cambios = ['estado' => 'aprobado', 'aprobado_en' => now(), 'updated_at' => now()];

    $tipo === 'cliente'
        ? DB::table('sol_clientes')->where('usuario_id', $id)->update($cambios)
        : DB::table('prv_proveedores')->where('usuario_titular_id', $id)->update($cambios);
}

it('edita nombres y apellidos de una cuenta no verificada y la lectura devuelve lo nuevo', function (string $ruta, string $app) {
    registrarParaMisDatos($ruta, 'rosa.edita', '+59170000021', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.edita', $app);

    $antes = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos.edicion');
    expect($antes['nombres'])->toBe(['editable' => true, 'motivo' => null])
        ->and($antes['correo_respaldo'])->toBe(['editable' => true, 'motivo' => null, 'requiere_password' => false])
        ->and($antes['telefono']['editable'])->toBeFalse()
        ->and($antes['telefono']['motivo'])->toContain('Cambiar teléfono');

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['nombres' => 'Rosa María', 'apellidos' => 'Condori Quispe'])
        ->assertOk()
        ->assertJsonPath('datos.nombres', 'Rosa María')
        ->assertJsonPath('datos.apellidos', 'Condori Quispe')
        ->assertJsonPath('datos.nombre_completo', 'Rosa María Condori Quispe');

    $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->assertJsonPath('datos.nombres', 'Rosa María');
    expect(DB::table('plt_bitacoras')->where('tabla', 'sec_personas')->where('accion', 'actualizado')->exists())->toBeTrue();
})->with([
    'cliente' => ['/api/clientes/registro', 'cliente'],
    'proveedor' => ['/api/proveedores/registro', 'proveedor'],
]);

it('con la cuenta verificada rechaza el nombre con su motivo y la lectura lo marca no editable', function (string $ruta, string $app) {
    registrarParaMisDatos($ruta, 'rosa.verificada', '+59170000022', '7845123 SC');
    aprobarParaMisDatos('rosa.verificada', $app);
    $sesion = entrarParaMisDatos('rosa.verificada', $app);

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['nombres' => 'Otro'])
        ->assertStatus(422)
        ->assertJsonPath('codigo', 'identidad_verificada')
        ->assertJsonPath('message', 'Tu cuenta ya está aprobada: para corregir tu nombre, envía una solicitud de cambio.');

    $edicion = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos.edicion');
    expect($edicion['nombres']['editable'])->toBeFalse()
        ->and($edicion['apellidos']['motivo'])->toContain('aprobada')
        ->and($edicion['correo_respaldo']['editable'])->toBeTrue()
        ->and(DB::table('sec_personas')->value('nombres'))->toBe('Rosa');
})->with([
    'cliente' => ['/api/clientes/registro', 'cliente'],
    'proveedor' => ['/api/proveedores/registro', 'proveedor'],
]);

it('cambia el correo de respaldo sin pedir contraseña y avisa al correo anterior (ADR 0082)', function () {
    Notification::fake();
    registrarParaMisDatos('/api/clientes/registro', 'rosa.correo', '+59170000023', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.correo', 'cliente');

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => 'nuevo@correo.test'])
        ->assertOk()
        ->assertJsonPath('datos.correo_respaldo', 'nuevo@correo.test')
        ->assertJsonPath('datos.edicion.correo_respaldo.requiere_password', false);

    Notification::assertSentOnDemand(CorreoDeRespaldoCambiado::class, fn ($n, $canales, $destino) => $destino->routes['mail'] === 'rosa.correo@correo.test');
    $bitacora = DB::table('plt_bitacoras')->where('tabla', 'sec_usuarios')->where('accion', 'actualizado')->orderByDesc('id')->first();
    expect(json_encode($bitacora))->not->toContain('nuevo@correo.test')->not->toContain('rosa.correo@correo.test');
});

it('una cuenta creada por celular, sin usuario ni contraseña, cambia su correo de respaldo', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.celular', '+59170000026', '7845126 SC');
    $sesion = entrarParaMisDatos('rosa.celular', 'cliente');
    // Como nace una cuenta por celular verificado: sin usuario ni contraseña que comprobar.
    DB::table('sec_usuarios')->where('username', 'rosa.celular')->update(['username' => null, 'password' => null]);

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => 'celular@correo.test'])
        ->assertOk()
        ->assertJsonPath('datos.username', null)
        ->assertJsonPath('datos.correo_respaldo', 'celular@correo.test');
});

it('acepta e ignora el campo password que todavía envían las apps instaladas, sin límite de intentos', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.clave', '+59170000024', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.clave', 'cliente');

    foreach (range(1, 6) as $intento) {
        $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => "nuevo{$intento}@correo.test", 'password' => 'cualquiera'])
            ->assertOk()
            ->assertJsonPath('datos.correo_respaldo', "nuevo{$intento}@correo.test");
    }

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['password' => 'cualquiera'])
        ->assertStatus(422)->assertJsonValidationErrors('cambios');
});

it('rechaza un correo inválido o ya usado por otra cuenta del mismo tipo', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.uno', '+59170000025', '7845123 SC');
    registrarParaMisDatos('/api/clientes/registro', 'rosa.dos', '+59170000026', '1234567', ['nombres' => 'Dos', 'apellidos' => 'Otra', 'nombre' => 'Dos Otra']);
    $sesion = entrarParaMisDatos('rosa.uno', 'cliente');

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => 'no-es-correo', 'password' => 'Clave1234'])
        ->assertStatus(422)->assertJsonValidationErrors('correo_respaldo');
    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => 'rosa.dos@correo.test', 'password' => 'Clave1234'])
        ->assertStatus(422)->assertJsonValidationErrors('correo_respaldo');
});

it('rechaza con 422 y motivo los campos que no se editan por acá y un cuerpo sin cambios', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.fija', '+59170000027', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.fija', 'cliente');

    $respuesta = $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', [
        'documento_numero' => '999', 'username' => 'otro', 'telefono' => '+59170999999', 'tipo_cuenta' => 'proveedor', 'estado' => 'aprobado',
    ])->assertStatus(422);

    $respuesta->assertJsonValidationErrors(['documento_numero', 'username', 'telefono', 'tipo_cuenta', 'estado']);
    expect($respuesta->json('errors.telefono.0'))->toContain('Cambiar teléfono');

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', [])->assertStatus(422)->assertJsonValidationErrors('cambios');
    expect(DB::table('sec_usuarios')->where('username', 'rosa.fija')->value('telefono'))->toBe('+59170000027');
});

it('sin token responde 401 y cada cuenta edita solo lo suyo', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.a', '+59170000028', '7845123 SC');
    registrarParaMisDatos('/api/clientes/registro', 'rosa.b', '+59170000029', '1234567', ['nombres' => 'Bea', 'apellidos' => 'Otra', 'nombre' => 'Bea Otra']);
    $this->patchJson('/api/cuenta/mis-datos', ['nombres' => 'X'])->assertStatus(401);

    $this->withToken(entrarParaMisDatos('rosa.a', 'cliente'))->patchJson('/api/cuenta/mis-datos', ['nombres' => 'Ana'])->assertOk();

    expect(DB::table('sec_personas')->where('documento_numero', '1234567')->value('nombres'))->toBe('Bea')
        ->and(DB::table('sec_personas')->where('documento_numero', '7845123SC')->value('nombres'))->toBe('Ana');
});

it('con la cuenta en eliminación responde 403 cuenta_en_eliminacion', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.baja', '+59170000030', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.baja', 'cliente');
    DB::table('sec_eliminaciones')->insert([
        'usuario_id' => DB::table('sec_usuarios')->where('username', 'rosa.baja')->value('id'), 'tipo_cuenta' => 'cliente',
        'estado' => 'solicitada', 'solicitada_en' => now(), 'ejecutar_desde' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['nombres' => 'X'])->assertStatus(403)->assertJsonPath('codigo', 'cuenta_en_eliminacion');
});

it('trae el estado de la cuenta a la vista: estado, faltantes, espera y permisos calculados por el servidor (ADR 0066)', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.cliente', '+59170000001', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.cliente', 'cliente');

    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos)->toMatchArray(['estado' => 'pendiente', 'documentos_faltantes' => ['selfie', 'cedula_anverso', 'cedula_reverso'], 'verificada_por_oficina' => false, 'en_espera' => null])
        ->and($datos['permisos'])->toBe(['puede_publicar' => false, 'recibe_solicitudes' => false, 've_solicitudes' => false, 'puede_ofertar' => false]);

    // Aprobada, publica; en espera, no (y el motivo y la fecha llegan para mostrarlos).
    DB::table('sol_clientes')->update(['estado' => 'aprobado']);
    expect($this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->json('datos.permisos'))->toBe(['puede_publicar' => true, 'recibe_solicitudes' => false, 've_solicitudes' => false, 'puede_ofertar' => false]);

    DB::table('sol_clientes')->update(['en_espera_desde' => now(), 'en_espera_motivo' => 'Revisión de la oficina']);
    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->json('datos');

    expect($datos['permisos'])->toBe(['puede_publicar' => false, 'recibe_solicitudes' => false, 've_solicitudes' => false, 'puede_ofertar' => false])
        ->and($datos['en_espera']['motivo'])->toBe('Revisión de la oficina')
        ->and($datos['en_espera']['desde'])->not->toBeNull()
        ->and($datos['estado'])->toBe('aprobado');
});

it('el operador ve verificada_por_oficina (ya no null) y si recibe solicitudes nuevas', function () {
    registrarParaMisDatos('/api/proveedores/registro', 'rosa.pro', '+59170000002', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.pro', 'proveedor');
    DB::table('prv_proveedores')->update(['estado' => 'aprobado']);

    $datos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos');

    expect($datos['estado'])->toBe('aprobado')
        ->and($datos['permisos'])->toBe(['puede_publicar' => false, 'recibe_solicitudes' => true, 've_solicitudes' => true, 'puede_ofertar' => true]);

    DB::table('prv_proveedores')->update(['en_espera_desde' => now(), 'en_espera_motivo' => 'Revisión']);

    $r = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos');
    expect($r->json('datos.permisos.recibe_solicitudes'))->toBeFalse()
        ->and($r->json('datos.permisos.ve_solicitudes'))->toBeFalse()
        ->and($r->json('datos.permisos.puede_ofertar'))->toBeFalse();
});

it('la cuenta de proveedor en revisión ve las solicitudes pero no oferta (ADR 0094)', function () {
    registrarParaMisDatos('/api/proveedores/registro', 'rosa.pro', '+59170000002', '7845123 SC');
    $sesion = entrarParaMisDatos('rosa.pro', 'proveedor');

    $permisos = $this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->assertOk()->json('datos.permisos');

    expect($permisos)->toBe(['puede_publicar' => false, 'recibe_solicitudes' => false, 've_solicitudes' => true, 'puede_ofertar' => false]);

    DB::table('prv_proveedores')->update(['estado' => 'suspendido']);
    expect($this->withToken($sesion)->getJson('/api/cuenta/mis-datos')->json('datos.permisos.ve_solicitudes'))->toBeFalse();
});

it('compara el correo de respaldo sin distinguir mayúsculas y permite el de una cuenta de la otra app', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.uno', '+59170000025', '7845123 SC');
    registrarParaMisDatos('/api/clientes/registro', 'rosa.dos', '+59170000026', '1234567', ['nombres' => 'Dos', 'apellidos' => 'Otra', 'nombre' => 'Dos Otra']);
    registrarParaMisDatos('/api/proveedores/registro', 'luis.op', '+59170000027', '2222333', ['nombres' => 'Luis', 'apellidos' => 'Rojas', 'nombre' => 'Luis Rojas']);
    $sesion = entrarParaMisDatos('rosa.uno', 'cliente');

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => ' Rosa.Dos@Correo.TEST '])
        ->assertStatus(422)->assertJsonValidationErrors('correo_respaldo');
    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => 'Luis.Op@correo.test'])->assertOk();

    expect(DB::table('sec_usuarios')->where('username', 'rosa.uno')->value('email'))->toBe('luis.op@correo.test');
});

it('si otra cuenta toma el correo justo antes de guardar, responde 422 correo_en_uso y no 500', function () {
    registrarParaMisDatos('/api/clientes/registro', 'rosa.uno', '+59170000025', '7845123 SC');
    registrarParaMisDatos('/api/clientes/registro', 'rosa.dos', '+59170000026', '1234567', ['nombres' => 'Dos', 'apellidos' => 'Otra', 'nombre' => 'Dos Otra']);
    $sesion = entrarParaMisDatos('rosa.uno', 'cliente');

    // La cuenta de la sesión puede ser una subclase de `SecUser`: se escucha a cualquier modelo.
    Event::listen('eloquent.updating: *', function (string $evento, array $modelos): void {
        $cuenta = $modelos[0];

        if ($cuenta instanceof SecUser && $cuenta->username === 'rosa.uno' && $cuenta->isDirty('email')) {
            DB::table('sec_usuarios')->where('username', 'rosa.dos')->update(['email' => $cuenta->email]);
        }
    });

    $this->withToken($sesion)->patchJson('/api/cuenta/mis-datos', ['correo_respaldo' => 'nuevo@correo.test'])
        ->assertStatus(422)->assertJsonPath('codigo', 'correo_en_uso')->assertJsonValidationErrors('correo_respaldo');
});
