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
 * Registro del cliente sin usuario ni contraseña (ADR 0086, A8, y 0089): el token de la verificación fija el correo, se
 * gasta en la misma transacción que crea la cuenta y la respuesta trae el token de dispositivo. El celular es obligatorio
 * y queda como dato de contacto sin verificar; un token de celular (SMS retirado) ya no sirve.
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
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
        'agrega_correo_a_sec_verificaciones_telefono',
        'agrega_correo_verificado_en_a_sec_usuarios',
        'agrega_datos_editados_en_a_sec_usuarios',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_tokens_dispositivo', 'prv_operadores', 'prv_proveedores', 'sol_cliente_contactos', 'sol_clientes', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles', 'sec_verificaciones_telefono'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }
});

/** Una verificación por correo confirmada (ADR 0089): devuelve el token en claro (solo existe aquí) y el correo. */
function tokenDeCelular(string $app = 'cliente', string $correo = 'rosa@example.com', array $extra = []): array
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

function cuerpoPorCelular(string $token, array $extra = []): array
{
    return array_merge([
        'token_de_verificacion' => $token,
        'telefono' => '+59170012345',
        'nombre' => 'Rosa',
        'apellido' => 'Condori',
        'documento_identidad' => ['numero' => '1000002'],
        'mayor_de_edad' => true,
        'acepta_terminos_version' => (string) config('legal.documentos.terminos.version'),
        'acepta_privacidad_version' => (string) config('legal.documentos.privacidad.version'),
        'uuid_dispositivo' => (string) Str::uuid(),
        'nombre_dispositivo' => 'Moto G84',
    ], $extra);
}

function registrarPorCelular(array $cuerpo)
{
    return test()->postJson('/api/clientes/registro-por-celular', $cuerpo);
}

it('crea la cuenta sin usuario ni contraseña, con el correo verificado y el celular sin verificar, y entrega el token de dispositivo', function () {
    [$token] = tokenDeCelular();

    $r = registrarPorCelular(cuerpoPorCelular($token));

    $r->assertCreated()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('usuario.telefono_verificado', false)
        ->assertJsonPath('usuario.correo_verificado', true)
        ->assertJsonPath('usuario.username', null)
        ->assertJsonPath('cliente.estado', 'pendiente')
        ->assertJsonPath('falta', ['documento']);
    expect($r->json('token'))->toBeString()->toContain('|');

    $usuario = SecUser::query()->firstOrFail();
    expect($usuario->username)->toBeNull()
        ->and($usuario->password)->toBeNull()
        ->and($usuario->email)->toBe('rosa@example.com')
        ->and($usuario->correo_verificado_en)->not->toBeNull()
        ->and($usuario->telefono)->toBe('+59170012345')
        ->and($usuario->telefono_verificado_en)->toBeNull()
        ->and($usuario->name)->toBe('Rosa Condori')
        ->and(DB::table('sol_clientes')->where('usuario_id', $usuario->id)->count())->toBe(1)
        ->and(DB::table('sec_aceptaciones')->where('usuario_id', $usuario->id)->count())->toBe(2)
        ->and(DB::table('sec_tokens_dispositivo')->where('usuario_id', $usuario->id)->count())->toBe(1)
        ->and(SecVerificacionDeTelefono::query()->whereNotNull('token_usado_en')->count())->toBe(1);
});

it('no sirve de nuevo el mismo token', function () {
    [$token] = tokenDeCelular();
    registrarPorCelular(cuerpoPorCelular($token))->assertCreated();

    registrarPorCelular(cuerpoPorCelular($token))->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');
    expect(SecUser::query()->count())->toBe(1);
});

it('rechaza el token inexistente, de la app proveedor, vencido o de celular', function (string $caso) {
    [$token] = match ($caso) {
        'proveedor' => tokenDeCelular('proveedor'),
        'vencido' => tokenDeCelular('cliente', 'rosa@example.com', ['token_vence_en' => now()->subMinute()]),
        'de_celular' => tokenDeCelular('cliente', 'rosa@example.com', ['correo' => null, 'telefono' => '+59170012345', 'canal' => 'sms']),
        default => ['no-existe-'.Str::random(20)],
    };

    registrarPorCelular(cuerpoPorCelular($token))->assertStatus(422)->assertJsonPath('codigo', 'token_de_verificacion_invalido');
    expect(SecUser::query()->count())->toBe(0);
})->with(['inexistente', 'proveedor', 'vencido', 'de_celular']);

it('responde 409 si el celular de contacto ya tiene cuenta de cliente y no gasta el token', function () {
    [$primero] = tokenDeCelular();
    registrarPorCelular(cuerpoPorCelular($primero))->assertCreated();

    [$segundo] = tokenDeCelular('cliente', 'otra@example.com');
    registrarPorCelular(cuerpoPorCelular($segundo))->assertStatus(409)->assertJsonPath('codigo', 'cuenta_ya_registrada');

    expect(SecUser::query()->count())->toBe(1)
        ->and(SecVerificacionDeTelefono::query()->whereNull('token_usado_en')->count())->toBe(1);
});

it('permite el mismo teléfono con una cuenta de proveedor', function () {
    $proveedor = SecUser::query()->create(['name' => 'Prov', 'username' => 'prov.uno', 'password' => 'secreto', 'tipo_cuenta' => 'proveedor', 'telefono' => '+59170012345']);
    expect($proveedor->exists)->toBeTrue();

    [$token] = tokenDeCelular();
    registrarPorCelular(cuerpoPorCelular($token))->assertCreated();
    expect(SecUser::query()->count())->toBe(2);
});

it('guarda la versión legal que mostró la app, aunque sea vieja, sin rechazar el registro', function () {
    [$token] = tokenDeCelular();

    registrarPorCelular(cuerpoPorCelular($token, ['acepta_terminos_version' => '1999-1']))->assertCreated();
    expect(DB::table('sec_aceptaciones')->where('documento', 'terminos')->value('version'))->toBe('1999-1')
        ->and(DB::table('sec_aceptaciones')->where('app', 'cliente')->whereNull('uuid_dispositivo')->count())->toBe(2)
        ->and(SecVerificacionDeTelefono::query()->whereNotNull('token_usado_en')->count())->toBe(1);
});

it('registra sin los campos de aceptación y anota las versiones vigentes', function () {
    [$token] = tokenDeCelular();
    $cuerpo = cuerpoPorCelular($token);
    unset($cuerpo['mayor_de_edad'], $cuerpo['acepta_terminos_version'], $cuerpo['acepta_privacidad_version']);

    registrarPorCelular($cuerpo)->assertCreated();
    expect(DB::table('sec_aceptaciones')->pluck('version', 'documento')->all())->toEqual([
        'terminos' => config('legal.documentos.terminos.version'),
        'privacidad' => config('legal.documentos.privacidad.version'),
    ]);
});

it('valida los campos obligatorios', function () {
    registrarPorCelular([])->assertStatus(422)->assertJsonValidationErrors(['token_de_verificacion', 'telefono', 'nombre', 'apellido', 'uuid_dispositivo']);
});

it('responde 503 con el acceso por celular apagado', function () {
    config(['verificacion.celular.activo' => false]);
    [$token] = tokenDeCelular();

    registrarPorCelular(cuerpoPorCelular($token))->assertStatus(503)->assertJsonPath('codigo', 'canal_no_disponible');
    expect(SecVerificacionDeTelefono::query()->whereNull('token_usado_en')->count())->toBe(1);
});

it('es atómico: si falla la creación, el token no queda gastado', function () {
    [$token] = tokenDeCelular();
    // La sesión se abre al final, con la cuenta y la ficha ya escritas: si falla, todo se deshace.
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

    expect(fn () => registrarPorCelular(cuerpoPorCelular($token)))->toThrow(RuntimeException::class);

    expect(SecUser::query()->count())->toBe(0)
        ->and(SecVerificacionDeTelefono::query()->whereNull('token_usado_en')->count())->toBe(1)
        ->and(DB::table('sol_clientes')->count())->toBe(0);
});

it('guarda la cédula del registro en la persona de la cuenta, (ADR 0093)', function () {
    [$token] = tokenDeCelular();
    registrarPorCelular(cuerpoPorCelular($token, ['documento_identidad' => ['numero' => '7845123-1A lp']]))->assertCreated();

    expect(DB::table('sec_personas')->first())->toMatchArray(['documento_tipo' => 'ci', 'documento_numero' => '7845123-1ALP', 'nombres' => 'Rosa', 'apellidos' => 'Condori'])
        ->and(DB::table('sec_usuarios')->value('persona_id'))->not->toBeNull();
});

it('exige la cédula con formato boliviano y no gasta el token', function (mixed $documento, string $error) {
    [$token] = tokenDeCelular();
    $cuerpo = cuerpoPorCelular($token, ['documento_identidad' => $documento]);

    if ($documento === null) {
        unset($cuerpo['documento_identidad']);
    }

    registrarPorCelular($cuerpo)->assertStatus(422)->assertJsonValidationErrors([$error]);
    expect(DB::table('sec_usuarios')->count())->toBe(0);
})->with([
    'sin cédula' => [null, 'documento_identidad'],
    'letras' => [['numero' => 'ABCDEFG'], 'documento_identidad.numero'],
    'corta' => [['numero' => '12'], 'documento_identidad.numero'],
    'tipo inválido' => [['tipo' => 'otro', 'numero' => '1234567'], 'documento_identidad.tipo'],
]);
