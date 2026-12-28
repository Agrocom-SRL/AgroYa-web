<?php

use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\ContactoVerificado;
use App\Dominios\Seguridad\Contratos\RegistroPorCelular;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * Registro del proveedor por celular, sin usuario ni contraseña (ADR 0086, A9): el token de la verificación fija el
 * teléfono, se gasta en la misma transacción que crea la cuenta y la respuesta trae el token de dispositivo.
 */

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    Cache::flush();
    config(['verificacion.celular.activo' => true]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'hace_opcionales_username_y_password_de_sec_usuarios',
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
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_versiones_a_prv_documentos',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
        'agrega_correo_a_sec_verificaciones_telefono',
        'agrega_correo_verificado_en_a_sec_usuarios',
        'agrega_datos_editados_en_a_sec_usuarios',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_tokens_dispositivo', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles', 'sec_verificaciones_telefono'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** Una verificación por correo confirmada (ADR 0089): devuelve el token en claro (solo existe aquí) y el correo. */
function tokenDeCelularProveedor(string $app = 'proveedor', string $correo = 'carlos@example.com', array $extra = []): array
{
    $token = Str::random(40);
    SecVerificacionDeTelefono::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'telefono' => null,
        'correo' => $correo,
        'app' => $app,
        'canal' => 'correo',
        'intentos' => 0,
        'codigo_hash' => str_repeat('a', 64),
        'vence_en' => now()->addMinutes(10),
        'verificada_en' => now(),
        'token_hash' => TokensDeVerificacionDeTelefono::hash($token),
        'token_vence_en' => now()->addMinutes(30),
    ], $extra));

    return [$token, $correo];
}

function cuerpoPorCelularProveedor(string $token, array $extra = []): array
{
    return array_merge([
        'token_de_verificacion' => $token,
        'telefono' => '+59170012345',
        'nombre' => 'Carlos',
        'apellido' => 'Mamani',
        'documento_identidad' => ['numero' => '1000003'],
        'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
        'nombre_dispositivo' => 'Moto G84',
    ], $extra);
}

function registrarProveedorPorCelular(array $cuerpo)
{
    return test()->postJson('/api/proveedores/registro-por-celular', $cuerpo);
}

it('crea la cuenta sin usuario ni contraseña, con el correo verificado y el celular sin verificar, y entrega el token de dispositivo', function () {
    [$token] = tokenDeCelularProveedor();

    $r = registrarProveedorPorCelular(cuerpoPorCelularProveedor($token));

    $r->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('usuario.telefono_verificado', false)
        ->assertJsonPath('usuario.correo_verificado', true)
        ->assertJsonPath('usuario.username', null)
        ->assertJsonPath('rol.name', 'proveedor')
        ->assertJsonPath('proveedor.estado', 'pendiente')
        ->assertJsonPath('proveedor.tipo', 'independiente')
        ->assertJsonPath('siguiente_paso', 'subir_documentos');
    expect($r->json('token'))->toBeString()->toContain('|');

    $usuario = SecUser::query()->firstOrFail();
    expect($usuario->username)->toBeNull()
        ->and($usuario->password)->toBeNull()
        ->and($usuario->email)->toBe('carlos@example.com')
        ->and($usuario->correo_verificado_en)->not->toBeNull()
        ->and($usuario->telefono)->toBe('+59170012345')
        ->and($usuario->telefono_verificado_en)->toBeNull()
        ->and($usuario->name)->toBe('Carlos Mamani')
        ->and(DB::table('prv_proveedores')->where('usuario_titular_id', $usuario->id)->value('estado'))->toBe('pendiente')
        ->and(DB::table('prv_operadores')->where('usuario_id', $usuario->id)->count())->toBe(1)
        ->and(DB::table('sec_usuario_roles')->where('usuario_id', $usuario->id)->count())->toBe(2)
        ->and(DB::table('sec_aceptaciones')->where('usuario_id', $usuario->id)->count())->toBe(2)
        ->and(DB::table('sec_tokens_dispositivo')->where('usuario_id', $usuario->id)->count())->toBe(1)
        ->and(SecVerificacionDeTelefono::query()->whereNotNull('token_usado_en')->count())->toBe(1);
});

it('un tipo tercero de una app vieja se ignora sin error: la cuenta nace independiente, con su propio operador', function () {
    // Decisión del dueño (2026-12-21, ADR 0101): el registro público ya no crea proveedores `tercero`.
    [$token] = tokenDeCelularProveedor();

    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token, ['tipo' => 'tercero']))
        ->assertCreated()->assertJsonPath('proveedor.tipo', 'independiente');

    expect(DB::table('sec_usuario_roles')->count())->toBe(2)->and(DB::table('prv_operadores')->count())->toBe(1);
});

it('un tipo propio tampoco se acepta, pero ya no responde 422: se ignora igual que cualquier otro valor viejo', function () {
    [$token] = tokenDeCelularProveedor();

    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token, ['tipo' => 'propio']))
        ->assertCreated()->assertJsonPath('proveedor.tipo', 'independiente');
});

it('no sirve de nuevo el mismo token', function () {
    [$token] = tokenDeCelularProveedor();
    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token))->assertCreated();

    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token))->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');
    expect(SecUser::query()->count())->toBe(1);
});

it('rechaza el token inexistente, de la app cliente, vencido o de celular', function (string $caso) {
    [$token] = match ($caso) {
        'cliente' => tokenDeCelularProveedor('cliente'),
        'vencido' => tokenDeCelularProveedor('proveedor', 'carlos@example.com', ['token_vence_en' => now()->subMinute()]),
        'de_celular' => tokenDeCelularProveedor('proveedor', 'carlos@example.com', ['correo' => null, 'telefono' => '+59170012345', 'canal' => 'sms']),
        default => ['no-existe-'.Str::random(20)],
    };

    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token))->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');
    expect(SecUser::query()->count())->toBe(0);
})->with(['inexistente', 'cliente', 'vencido', 'de_celular']);

it('responde 409 si el celular de contacto ya tiene cuenta de proveedor y no gasta el token', function () {
    [$primero] = tokenDeCelularProveedor();
    registrarProveedorPorCelular(cuerpoPorCelularProveedor($primero))->assertCreated();

    [$segundo] = tokenDeCelularProveedor('proveedor', 'otro@example.com');
    registrarProveedorPorCelular(cuerpoPorCelularProveedor($segundo))->assertStatus(409)->assertJsonPath('codigo', 'cuenta_ya_registrada');

    expect(SecUser::query()->count())->toBe(1)
        ->and(SecVerificacionDeTelefono::query()->whereNull('token_usado_en')->count())->toBe(1);
});

it('traduce la carrera del índice único del teléfono a 409 sin gastar el token', function () {
    [$token] = tokenDeCelularProveedor();
    // Otra petición con el mismo celular de contacto gana la carrera justo antes de guardar la cuenta.
    SecUser::creating(function (SecUser $cuenta): void {
        static $una = false;
        if (! $una) {
            $una = true;
            DB::table('sec_usuarios')->insert(['name' => 'Otra', 'tipo_cuenta' => 'proveedor', 'telefono' => $cuenta->telefono, 'type' => 'interno', 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    });

    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token))->assertStatus(409)->assertJsonPath('codigo', 'cuenta_ya_registrada');

    expect(SecVerificacionDeTelefono::query()->whereNull('token_usado_en')->count())->toBe(1)
        ->and(DB::table('prv_proveedores')->count())->toBe(0);
});

it('permite el mismo teléfono con una cuenta de cliente', function () {
    SecUser::query()->create(['name' => 'Cli', 'username' => 'cli.uno', 'password' => 'secreto', 'tipo_cuenta' => 'cliente', 'telefono' => '+59170012345']);

    [$token] = tokenDeCelularProveedor();
    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token))->assertCreated();
    expect(SecUser::query()->count())->toBe(2);
});

it('guarda la versión legal que mostró la app, aunque sea vieja, sin rechazar el registro', function () {
    [$token] = tokenDeCelularProveedor();

    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token, ['acepta_terminos_version' => '1999-1']))->assertCreated();
    expect(DB::table('sec_aceptaciones')->where('documento', 'terminos')->value('version'))->toBe('1999-1')
        ->and(DB::table('sec_aceptaciones')->where('app', 'proveedor')->whereNull('uuid_dispositivo')->count())->toBe(2)
        ->and(SecVerificacionDeTelefono::query()->whereNotNull('token_usado_en')->count())->toBe(1);
});

it('registra sin los campos de aceptación y anota las versiones vigentes', function () {
    [$token] = tokenDeCelularProveedor();
    $cuerpo = cuerpoPorCelularProveedor($token);
    unset($cuerpo['mayor_de_edad'], $cuerpo['acepta_terminos_version'], $cuerpo['acepta_privacidad_version']);

    registrarProveedorPorCelular($cuerpo)->assertCreated();
    expect(DB::table('sec_aceptaciones')->pluck('version', 'documento')->all())->toEqual([
        'terminos' => config('legal.documentos.terminos.version'),
        'privacidad' => config('legal.documentos.privacidad.version'),
    ]);
});

it('valida los campos obligatorios', function () {
    registrarProveedorPorCelular([])->assertStatus(422)->assertJsonValidationErrors(['token_de_verificacion', 'telefono', 'nombre', 'apellido', 'uuid_dispositivo']);
});

it('responde 503 con el acceso por celular apagado', function () {
    config(['verificacion.celular.activo' => false]);
    [$token] = tokenDeCelularProveedor();

    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token))->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
    expect(SecVerificacionDeTelefono::query()->whereNull('token_usado_en')->count())->toBe(1);
});

it('es atómico: si falla la apertura de la sesión, el token no queda gastado', function () {
    [$token] = tokenDeCelularProveedor();
    $real = app(RegistroPorCelular::class);
    $this->app->instance(RegistroPorCelular::class, new class($real) implements RegistroPorCelular
    {
        public function __construct(private readonly RegistroPorCelular $real) {}

        public function activo(): bool
        {
            return $this->real->activo();
        }

        public function canjear(?string $token, TipoCuenta $app): ContactoVerificado
        {
            return $this->real->canjear($token, $app);
        }

        public function marcarContactoVerificado(int $usuarioId, ContactoVerificado $contacto): void
        {
            $this->real->marcarContactoVerificado($usuarioId, $contacto);
        }

        public function aceptarDocumentosLegales(int $usuarioId, TipoCuenta $app, ?string $terminosVersion, ?string $privacidadVersion): void
        {
            $this->real->aceptarDocumentosLegales($usuarioId, $app, $terminosVersion, $privacidadVersion);
        }

        public function abrirSesion(int $usuarioId, string $uuidDispositivo, ?string $nombreDispositivo, ?string $rol = null): array
        {
            throw new RuntimeException('falla');
        }
    });
    $this->withoutExceptionHandling();

    expect(fn () => registrarProveedorPorCelular(cuerpoPorCelularProveedor($token)))->toThrow(RuntimeException::class);

    expect(SecUser::query()->count())->toBe(0)
        ->and(SecVerificacionDeTelefono::query()->whereNull('token_usado_en')->count())->toBe(1)
        ->and(DB::table('prv_proveedores')->count())->toBe(0);
});

it('guarda la cédula del registro en la persona y en la ficha del proveedor (ADR 0093)', function () {
    [$token] = tokenDeCelularProveedor();
    registrarProveedorPorCelular(cuerpoPorCelularProveedor($token, ['documento_identidad' => ['tipo' => 'ci', 'numero' => '6543210 SC']]))->assertCreated();

    expect(DB::table('sec_personas')->value('documento_numero'))->toBe('6543210SC')
        ->and(DB::table('sec_usuarios')->value('persona_id'))->not->toBeNull()
        ->and(DB::table('prv_proveedores')->value('documento_identidad'))->toBe('6543210SC');
});
