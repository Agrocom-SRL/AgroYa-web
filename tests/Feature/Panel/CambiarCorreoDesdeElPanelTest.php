<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Proveedores\Aplicacion\RegistrarOperador;
use App\Dominios\Proveedores\Aplicacion\RegistrarProveedor;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CorreoDeRespaldoCambiado;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;

/*
 * La oficina carga o corrige el correo de un cliente, un proveedor o un operador desde su ficha (acompaña al ADR 0089:
 * el acceso a las apps es solo con el código por correo): en minúsculas, único por tipo de cuenta, queda sin verificar,
 * se cierran las sesiones abiertas y, si el anterior estaba verificado, se le avisa. La autorización del panel se
 * reemplaza por una que concede los permisos de la prueba.
 */

const CCC_OFICINA = 902;

/** @var list<string> permisos que concede la autorización de la prueba */
function cccPermisos(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    Cache::flush();
    Notification::fake();

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'create_sec_personas_table',
        'create_sec_usuario_preferencias_table',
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
        'crea_sec_contactos_referencia',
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

    foreach (['plt_bitacoras', 'sec_eliminaciones', 'sec_tokens_dispositivo', 'ntf_dispositivos', 'flo_drones', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_contactos_referencia', 'sol_clientes', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles', 'sec_verificaciones_telefono'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach (['cliente', 'proveedor', 'operador'] as $rol) {
        DB::table('sec_roles')->insert(['name' => $rol, 'description' => $rol, 'state' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    Event::fake([ProveedorRegistrado::class]);

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, cccPermisos(), true);
        }

        public function cascara(Request $request): array
        {
            return [];
        }

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function primerDestinoVisible(Request $request): string
        {
            return '/panel';
        }
    });

    cccPermisos([
        'solicitudes.cliente.crear', 'proveedores.proveedor.crear', 'proveedores.operador.crear',
        'solicitudes.cliente.cambiar_correo', 'proveedores.proveedor.cambiar_correo', 'proveedores.operador.cambiar_correo',
    ]);

    // Sin CSRF ni las guardas de la sesión del panel, pero con el enlace de modelos de la ruta (`{cliente}`, `{operador}`).
    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class, ExigirCambioDeContrasena::class]);
    $this->actingAs((new SecUser)->forceFill(['id' => CCC_OFICINA, 'name' => 'Oficina']), 'interno');
});

/** Una sesión abierta de la app en un dispositivo de la cuenta. */
function cccAbrirSesion(int $usuarioId): void
{
    DB::table('sec_tokens_dispositivo')->insert([
        'usuario_id' => $usuarioId,
        'rol_id' => (int) DB::table('sec_roles')->value('id'),
        'uuid_dispositivo' => (string) Str::uuid(),
        'token' => hash('sha256', Str::random(40)),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function cccCliente(string $telefono = '72288410'): int
{
    test()->post('/panel/cuentas/clientes', ['nombre' => 'Luis', 'apellido' => 'Antelo', 'email' => 'c'.$telefono.'@example.com', 'telefono' => $telefono])->assertRedirect();

    $id = (int) DB::table('sol_clientes')->orderByDesc('id')->value('id');
    // El alta exige correo (ADR 0089, enmienda del 2026-12-17); estas pruebas parten de una cuenta sin correo.
    DB::table('sec_usuarios')->where('id', DB::table('sol_clientes')->where('id', $id)->value('usuario_id'))->update(['email' => null]);

    return $id;
}

/**
 * Decisión del dueño (2026-12-21, ADR 0101): el panel ya no ofrece ni acepta `tipo=tercero`
 * (`RegistrarProveedorDesdePanelRequest`); estas pruebas de cambio de correo siguen necesitando un proveedor
 * `tercero` existente (el que ya tenían de antes de esta decisión), así que lo arman invocando el mismo caso de uso
 * que usaba el formulario, sin pasar por esa validación.
 */
function cccProveedor(string $tipo = 'tercero', string $telefono = '70011223', string $documento = '5566'): int
{
    $proveedor = app(RegistrarProveedor::class)->ejecutar([
        'tipo' => 'independiente', 'nombre' => 'Rodrigo Suárez', 'email' => 'p'.$telefono.'@example.com', 'telefono' => $telefono, 'nombre' => 'Rodrigo Suárez '.$documento,
        'nombres' => 'Rodrigo', 'apellidos' => 'Suárez', 'documento_identidad' => $documento.'1',
        'registrado_por' => CCC_OFICINA,
    ]);
    $id = ($tipo === 'tercero' ? Autorregistro::comoTerceroHeredado($proveedor) : $proveedor)->id;

    DB::table('sec_usuarios')->where('id', DB::table('prv_proveedores')->where('id', $id)->value('usuario_id'))->update(['email' => null]);

    return $id;
}

/**
 * Decisión del dueño (2026-12-21, ADR 0101): el alta de un operador bajo una empresa ya existente se retiró
 * del panel (ya no nacen empresas con varios operadores por ahí); estas pruebas de cambio de correo siguen
 * necesitando esa cuenta, así que la arman invocando el mismo caso de uso que usaba esa ruta.
 */
function cccOperador(int $proveedorId, string $telefono = '70099887'): int
{
    $id = app(RegistrarOperador::class)->ejecutarParaProveedor($proveedorId, CCC_OFICINA, [
        'nombre' => 'Carla Rojas', 'email' => 'o'.$telefono.'@example.com', 'telefono' => $telefono,
    ])->id;

    DB::table('sec_usuarios')->where('id', DB::table('prv_operadores')->where('id', $id)->value('usuario_id'))->update(['email' => null]);

    return $id;
}

function cccCuenta(string $tabla, int $id, string $columna = 'usuario_id'): object
{
    return DB::table('sec_usuarios')->where('id', DB::table($tabla)->where('id', $id)->value($columna))->first();
}

function cccSesionesAbiertas(int $usuarioId): int
{
    return DB::table('sec_tokens_dispositivo')->where('usuario_id', $usuarioId)->whereNull('deleted_at')->count();
}

test('la cuenta que crea la oficina queda con su autor: por eso acepta los términos en su primer ingreso (ADR 0108)', function () {
    expect((int) cccCuenta('sol_clientes', cccCliente())->created_by)->toBe(CCC_OFICINA);
});

test('la oficina carga el correo de un cliente: en minúsculas, sin verificar y con sus sesiones cerradas', function () {
    $clienteId = cccCliente();
    $cuenta = cccCuenta('sol_clientes', $clienteId);
    cccAbrirSesion($cuenta->id);

    $this->post("/panel/cuentas/clientes/{$clienteId}/correo", ['correo' => 'Luis.Antelo@Ejemplo.com'])
        ->assertRedirect("/panel/cuentas/clientes/{$clienteId}")
        ->assertSessionHas('estado', __('proveedores.correo.cambiado'));

    $cuenta = cccCuenta('sol_clientes', $clienteId);
    expect($cuenta->email)->toBe('luis.antelo@ejemplo.com')
        ->and($cuenta->correo_verificado_en)->toBeNull()
        ->and($cuenta->email_verificado_en)->toBeNull()
        ->and(cccSesionesAbiertas($cuenta->id))->toBe(0);

    // Bitácora: el cambio queda con quién lo hizo, pero sin el correo.
    $registro = DB::table('plt_bitacoras')->where('tabla', 'sec_usuarios')->where('registro_id', $cuenta->id)->where('accion', 'actualizado')->orderByDesc('id')->first();
    expect($registro)->not->toBeNull()
        ->and((int) $registro->usuario_id)->toBe(CCC_OFICINA)
        ->and((string) $registro->despues)->not->toContain('luis.antelo@ejemplo.com');

    // No había un correo verificado antes: no hay a quién avisar.
    Notification::assertNothingSent();
});

test('si el correo anterior estaba verificado, recibe el aviso de que se cambió', function () {
    $clienteId = cccCliente();
    $cuenta = cccCuenta('sol_clientes', $clienteId);
    DB::table('sec_usuarios')->where('id', $cuenta->id)->update(['email' => 'anterior@ejemplo.com', 'correo_verificado_en' => now()]);

    $this->post("/panel/cuentas/clientes/{$clienteId}/correo", ['correo' => 'nuevo@ejemplo.com'])->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(CorreoDeRespaldoCambiado::class, fn ($notificacion, array $canales, object $destino): bool => $destino->routes['mail'] === 'anterior@ejemplo.com');
    expect(cccCuenta('sol_clientes', $clienteId)->correo_verificado_en)->toBeNull();
});

test('la oficina carga el correo del titular de un proveedor y el de un operador', function () {
    $proveedorId = cccProveedor();
    $operadorId = cccOperador($proveedorId);
    $operador = cccCuenta('prv_operadores', $operadorId);
    cccAbrirSesion($operador->id);

    $this->post("/panel/cuentas/proveedores/{$proveedorId}/correo", ['correo' => 'rodrigo@ejemplo.com'])->assertRedirect("/panel/cuentas/proveedores/{$proveedorId}");
    $this->post("/panel/cuentas/operadores/{$operadorId}/correo", ['correo' => 'carla@ejemplo.com'])->assertRedirect("/panel/cuentas/operadores/{$operadorId}");

    expect(cccCuenta('prv_proveedores', $proveedorId, 'usuario_titular_id')->email)->toBe('rodrigo@ejemplo.com')
        ->and(cccCuenta('prv_operadores', $operadorId)->email)->toBe('carla@ejemplo.com')
        ->and(cccSesionesAbiertas($operador->id))->toBe(0);
});

test('un correo que no es válido no se guarda', function () {
    $clienteId = cccCliente();

    $this->postJson("/panel/cuentas/clientes/{$clienteId}/correo", ['correo' => 'no-es-correo'])->assertJsonValidationErrors('correo');
    $this->postJson("/panel/cuentas/clientes/{$clienteId}/correo", [])->assertJsonValidationErrors('correo');

    expect(cccCuenta('sol_clientes', $clienteId)->email)->toBeNull();
});

test('un correo que ya tiene otra cuenta del mismo tipo vuelve a la ficha con el aviso, sin decir cuál', function () {
    $primero = cccCliente('72288410');
    $segundo = cccCliente('72288411');
    $this->post("/panel/cuentas/clientes/{$primero}/correo", ['correo' => 'luis@ejemplo.com'])->assertSessionHasNoErrors();

    $this->post("/panel/cuentas/clientes/{$segundo}/correo", ['correo' => 'LUIS@ejemplo.com'])
        ->assertRedirect("/panel/cuentas/clientes/{$segundo}")
        ->assertSessionHasErrors(['correo' => __('proveedores.correo.ya_registrado_cliente')]);
    expect(cccCuenta('sol_clientes', $segundo)->email)->toBeNull();

    $tercero = cccProveedor('tercero', '70011223', '5566');
    $operadorId = cccOperador($tercero, '70099887');
    $this->post("/panel/cuentas/proveedores/{$tercero}/correo", ['correo' => 'rodrigo@ejemplo.com'])->assertSessionHasNoErrors();
    $this->post("/panel/cuentas/operadores/{$operadorId}/correo", ['correo' => 'rodrigo@ejemplo.com'])
        ->assertSessionHasErrors(['correo' => __('proveedores.correo.ya_registrado_proveedor')]);

    // El mismo correo sirve a una cuenta de cliente y a una de proveedor.
    $this->post("/panel/cuentas/operadores/{$operadorId}/correo", ['correo' => 'luis@ejemplo.com'])->assertSessionHasNoErrors();
});

test('el mismo correo que ya tiene la cuenta no cambia nada ni cierra sesiones', function () {
    $clienteId = cccCliente();
    $cuenta = cccCuenta('sol_clientes', $clienteId);
    DB::table('sec_usuarios')->where('id', $cuenta->id)->update(['email' => 'luis@ejemplo.com', 'correo_verificado_en' => now()]);
    cccAbrirSesion($cuenta->id);

    $this->post("/panel/cuentas/clientes/{$clienteId}/correo", ['correo' => 'Luis@Ejemplo.com'])
        ->assertSessionHas('estado', __('proveedores.correo.sin_cambios'));

    $cuenta = cccCuenta('sol_clientes', $clienteId);
    expect($cuenta->correo_verificado_en)->not->toBeNull()->and(cccSesionesAbiertas($cuenta->id))->toBe(1);
    Notification::assertNothingSent();
});

test('sin el permiso de cambiar el correo responde 403', function () {
    $clienteId = cccCliente();
    $operadorId = cccOperador($proveedorId = cccProveedor());
    cccPermisos(['solicitudes.cliente.cambiar_celular', 'proveedores.proveedor.cambiar_celular', 'proveedores.operador.cambiar_celular']);

    $this->post("/panel/cuentas/clientes/{$clienteId}/correo", ['correo' => 'a@ejemplo.com'])->assertForbidden();
    $this->post("/panel/cuentas/proveedores/{$proveedorId}/correo", ['correo' => 'b@ejemplo.com'])->assertForbidden();
    $this->post("/panel/cuentas/operadores/{$operadorId}/correo", ['correo' => 'c@ejemplo.com'])->assertForbidden();

    expect(DB::table('sec_usuarios')->whereIn('email', ['a@ejemplo.com', 'b@ejemplo.com', 'c@ejemplo.com'])->count())->toBe(0);
});

test('el administrador recibe los permisos de cambiar el correo', function () {
    $permisos = (new ReflectionClassConstant(SeguridadSeeder::class, 'PERMISOS'))->getValue();
    $deApp = array_merge(...array_values((array) config('permisos_app', [])));

    foreach (['solicitudes.cliente.cambiar_correo', 'proveedores.proveedor.cambiar_correo', 'proveedores.operador.cambiar_correo'] as $codigo) {
        expect($permisos)->toHaveKey($codigo)->and($deApp)->not->toContain($codigo);
    }
});

test('la ficha ofrece el formulario «Cambiar correo» con el correo actual', function () {
    $html = view('components.organisms.cuentas.cambiar-correo', [
        'correo' => ['actual' => 'luis@ejemplo.com', 'url' => '/panel/cuentas/clientes/7/correo'],
        'modalBase' => 'cliente',
        'nombre' => 'Luis Antelo',
        'errors' => new ViewErrorBag,
    ])->render();

    expect($html)->toContain('action="/panel/cuentas/clientes/7/correo"')
        ->and($html)->toContain('name="correo"')
        ->and($html)->toContain('form="cliente-correo-form"')
        ->and($html)->toContain('luis@ejemplo.com')
        ->and($html)->toContain(e(__('proveedores.correo.boton')));
});
