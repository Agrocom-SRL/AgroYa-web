<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Proveedores\Contratos\Eventos\ProveedorRegistrado;
use App\Dominios\Seguridad\Aplicacion\GestionarContactosDeReferencia;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Solicitudes\Aplicacion\RegistrarCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;

/*
 * Secciones de F6 (ADR 0096) en la ficha de un cliente: dispositivos y sesiones, eliminación de
 * cuenta, con su propio permiso de lectura (`seguridad.sesion.ver`, distinto de
 * `solicitudes.cliente.ver` que abre la ficha), y el cierre auditado de una sesión
 * (`POST /panel/cuentas/clientes/{usuarioId}/cerrar-sesion/{tokenId}`, permiso `seguridad.sesion.cerrar`).
 *
 * Decisión del dueño (2026-12-22): la ficha del cliente no muestra «Términos aceptados» ni
 * «Notificaciones» (esas secciones siguen en la ficha de Operadores); «Contacto de referencia» se
 * queda, porque la app de cliente sí lo captura. «Poner en espera» no entra en esta versión (es un
 * tema de cobro/suscripción que todavía no existe): solo «Cambiar celular» y «Cambiar correo» viven
 * dentro de la tarjeta lateral «Acciones de la cuenta».
 */

const SLF_OFICINA = 801;

/** @var list<string> permisos que concede la autorización de la prueba */
function slfPermisos(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();
    Cache::flush();
    RateLimiter::clear('registro-publico');

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_eliminaciones_table',
        'create_sec_usuarios_table',
        'hace_opcionales_username_y_password_de_sec_usuarios',
        'agrega_correo_verificado_en_a_sec_usuarios',
        'agrega_datos_editados_en_a_sec_usuarios',
        'create_sec_personas_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sec_aceptaciones_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table', 'create_sol_terreno_fotos_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_cliente_cambios_estado_table',
        'crea_sec_contactos_referencia',
        'create_prv_proveedores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_ntf_preferencias_avisos_table',
    ]);

    foreach ([
        'plt_bitacoras', 'sec_eliminaciones', 'sec_tokens_dispositivo', 'ntf_dispositivos', 'sec_aceptaciones', 'ntf_preferencias_avisos',
        'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_contactos_referencia', 'sol_clientes',
        'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_usuarios', 'sec_personas', 'sec_roles',
    ] as $tabla) {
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
            return in_array($codigoPermiso, slfPermisos(), true);
        }

        public function cascara(Request $request): array
        {
            return [
                'menu' => [], 'roles' => collect(), 'rolActivoId' => 1,
                'activeRoleLabel' => 'Administrador', 'userName' => 'Prueba', 'tema' => 'light', 'zonaHoraria' => null,
                'notifications' => [], 'menuBadges' => [], 'version' => 'prueba',
            ];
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

    slfPermisos(['solicitudes.cliente.crear', 'solicitudes.cliente.ver', 'seguridad.sesion.ver', 'seguridad.sesion.cerrar']);

    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class, ExigirCambioDeContrasena::class]);
    $this->actingAs((new SecUser)->forceFill(['id' => SLF_OFICINA, 'name' => 'Oficina']), 'interno');
});

/**
 * Crea un cliente con el mismo caso de uso que el alta pública y el alta a mano del panel
 * ({@see RegistrarCliente}) — sin pasar por el FormRequest del panel, que en este entorno local
 * tiene un `TypeError` propio de `attributes()` ajeno a esta tarea (ver nota del encargo).
 *
 * @return array{0: int, 1: int} [cliente_id, usuario_id]
 */
function slfCliente(string $nombre, string $telefono): array
{
    $cliente = app(RegistrarCliente::class)->ejecutar([
        'nombre' => $nombre,
        'email' => 'c'.$telefono.'@example.com',
        'tipo' => 'persona',
        'razon_social' => $nombre,
        'documento_fiscal' => null,
        'telefono' => $telefono,
        'registrado_por' => SLF_OFICINA,
    ]);

    return [$cliente->id, $cliente->usuario_id];
}

function slfToken(int $usuarioId, string $nombreDispositivo, bool $revocado = false): int
{
    $ahora = now();
    $id = DB::table('sec_tokens_dispositivo')->insertGetId([
        'usuario_id' => $usuarioId,
        'rol_id' => DB::table('sec_roles')->where('name', 'cliente')->value('id') ?? 1,
        'uuid_dispositivo' => (string) Str::uuid(),
        'nombre_dispositivo' => $nombreDispositivo,
        'token' => hash('sha256', (string) Str::random(40)),
        'created_at' => $ahora,
        'updated_at' => $ahora,
        'deleted_at' => $revocado ? $ahora : null,
    ]);

    return (int) $id;
}

function slfAceptacion(int $usuarioId, string $documento = 'terminos'): void
{
    DB::table('sec_aceptaciones')->insert([
        'usuario_id' => $usuarioId, 'documento' => $documento, 'version' => '1.0', 'aceptado_en' => now(), 'app' => 'cliente',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('con el permiso de ver sesiones, la ficha muestra dispositivos y eliminación', function () {
    [$clienteId, $usuarioId] = slfCliente('Luis Antelo', '71112222');
    slfToken($usuarioId, 'Moto G84 de Luis');
    slfAceptacion($usuarioId);
    DB::table('sec_eliminaciones')->insert([
        'usuario_id' => $usuarioId, 'tipo_cuenta' => 'cliente', 'origen' => 'app', 'estado' => 'solicitada',
        'solicitada_en' => now(), 'ejecutar_desde' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get("/panel/cuentas/clientes/{$clienteId}")
        ->assertOk()
        ->assertSee(__('solicitudes.cuentas.seccion_dispositivos'))
        ->assertSee('Moto G84 de Luis')
        ->assertSee(__('solicitudes.cuentas.seccion_eliminacion'));
});

test('sin el permiso de ver sesiones, la ficha no muestra dispositivos ni eliminación', function () {
    [$clienteId, $usuarioId] = slfCliente('Rosa Condori', '71112223');
    slfToken($usuarioId, 'iPhone de Rosa, único en la prueba');
    slfAceptacion($usuarioId);

    slfPermisos(['solicitudes.cliente.ver']);

    $this->get("/panel/cuentas/clientes/{$clienteId}")
        ->assertOk()
        ->assertDontSee('iPhone de Rosa, único en la prueba')
        ->assertDontSee(__('solicitudes.cuentas.seccion_dispositivos'))
        ->assertDontSee(__('solicitudes.cuentas.seccion_eliminacion'));
});

/*
 * Decisión del dueño (2026-12-22): la ficha del cliente quita «Términos aceptados» y
 * «Notificaciones» (siguen en la de Operadores), mantiene «Contacto de referencia» (la app de
 * cliente sí lo captura) y agrupa «Cambiar celular» y «Cambiar correo» —sin «Poner en espera»,
 * que no entra en esta versión— dentro de la tarjeta lateral «Acciones de la cuenta».
 */
test('la ficha del cliente muestra sus contactos de referencia, sin términos ni notificaciones, y agrupa cambiar celular y cambiar correo en «Acciones de la cuenta», sin poner en espera', function () {
    [$clienteId] = slfCliente('Luis Antelo', '71112236');
    app(GestionarContactosDeReferencia::class)->agregar(Cliente::query()->findOrFail($clienteId)->usuario_id, [
        'nombre' => 'Marta Villca', 'telefono' => '71112237',
    ]);
    $ahora = ['created_at' => now(), 'updated_at' => now()];
    $terreno = DB::table('sol_terrenos')->insertGetId(['cliente_id' => $clienteId, 'nombre' => 'La Esperanza', 'hectareas' => '100.0000', 'acceso_dificil' => false, ...$ahora]);
    DB::table('sol_solicitudes_servicio')->insert([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80.0000', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente', 'tipo_insumo' => 'liquido',
        'productos' => json_encode(['herbicida']), 'numero_aplicaciones' => 1, 'limpieza' => 'limpio', 'estado' => 'abierta', ...$ahora,
    ]);

    slfPermisos([
        'solicitudes.cliente.ver',
        'solicitudes.cliente.cambiar_celular',
        'solicitudes.cliente.cambiar_correo',
    ]);

    $contenido = $this->get("/panel/cuentas/clientes/{$clienteId}")->assertOk()->getContent();

    expect($contenido)
        ->toContain(__('seguridad.contactos_referencia.titulo'))
        ->toContain('Marta Villca')
        ->toContain('ag-tarjeta-relacion')
        ->not->toContain(__('solicitudes.cuentas.seccion_terminos'))
        ->not->toContain(__('solicitudes.cuentas.seccion_notificaciones'))
        ->not->toContain(__('proveedores.aprobacion.espera.poner_boton'));

    $inicioAcciones = mb_strpos($contenido, __('solicitudes.clientes.acciones_titulo'));
    $finAcciones = mb_strpos($contenido, __('solicitudes.clientes.seccion_relacionado'), $inicioAcciones);
    expect($inicioAcciones)->not->toBeFalse()->and($finAcciones)->not->toBeFalse();

    $tarjetaAcciones = mb_substr($contenido, $inicioAcciones, $finAcciones - $inicioAcciones);

    expect($tarjetaAcciones)
        ->toContain(__('proveedores.celular.boton'))
        ->toContain(__('proveedores.correo.boton'))
        ->not->toContain(__('proveedores.aprobacion.espera.poner_boton'));
});

test('la ficha de un cliente no muestra las sesiones ni los términos de otra cuenta', function () {
    [, $usuarioA] = slfCliente('Cliente A', '71112224');
    [$clienteB, $usuarioB] = slfCliente('Cliente B', '71112225');
    slfToken($usuarioA, 'Dispositivo exclusivo de A');
    slfToken($usuarioB, 'Dispositivo exclusivo de B');

    $this->get("/panel/cuentas/clientes/{$clienteB}")
        ->assertOk()
        ->assertSee('Dispositivo exclusivo de B')
        ->assertDontSee('Dispositivo exclusivo de A');
});

test('cerrar una sesión la revoca con borrado lógico y deja registro en la bitácora', function () {
    [$clienteId, $usuarioId] = slfCliente('Luis Antelo', '71112226');
    $tokenId = slfToken($usuarioId, 'Moto G84');

    $this->post("/panel/cuentas/clientes/{$usuarioId}/cerrar-sesion/{$tokenId}")
        ->assertRedirect("/panel/cuentas/clientes/{$clienteId}")
        ->assertSessionHas('estado', __('seguridad.sesion.cerrada'));

    $token = DB::table('sec_tokens_dispositivo')->where('id', $tokenId)->first();
    expect($token->deleted_at)->not->toBeNull()
        ->and((int) $token->updated_by)->toBe(SLF_OFICINA);

    // Soft delete, nunca DELETE físico (invariante 8 de CLAUDE.md): la fila sigue en la tabla.
    expect(DB::table('sec_tokens_dispositivo')->where('id', $tokenId)->count())->toBe(1);

    $registro = DB::table('plt_bitacoras')->where('tabla', 'sec_tokens_dispositivo')->where('registro_id', $tokenId)->where('accion', 'eliminado')->first();
    expect($registro)->not->toBeNull()
        ->and((int) $registro->usuario_id)->toBe(SLF_OFICINA);
});

test('cerrar una sesión sin el permiso responde 403 y no la revoca', function () {
    [, $usuarioId] = slfCliente('Luis Antelo', '71112227');
    $tokenId = slfToken($usuarioId, 'Moto G84');

    slfPermisos(['solicitudes.cliente.ver', 'seguridad.sesion.ver']);

    $this->post("/panel/cuentas/clientes/{$usuarioId}/cerrar-sesion/{$tokenId}")->assertForbidden();

    expect(DB::table('sec_tokens_dispositivo')->where('id', $tokenId)->value('deleted_at'))->toBeNull();
});

test('un token que no pertenece a ese usuario responde 404 y no se revoca', function () {
    [, $usuarioA] = slfCliente('Cliente A', '71112228');
    [, $usuarioB] = slfCliente('Cliente B', '71112229');
    $tokenDeA = slfToken($usuarioA, 'Dispositivo de A');

    // El token es de A; se intenta revocar pasando el usuarioId de B en la URL.
    $this->post("/panel/cuentas/clientes/{$usuarioB}/cerrar-sesion/{$tokenDeA}")->assertNotFound();

    expect(DB::table('sec_tokens_dispositivo')->where('id', $tokenDeA)->value('deleted_at'))->toBeNull();
});

test('cerrar dos veces la misma sesión no es un error y no duplica la bitácora', function () {
    [$clienteId, $usuarioId] = slfCliente('Luis Antelo', '71112230');
    $tokenId = slfToken($usuarioId, 'Moto G84');

    $this->post("/panel/cuentas/clientes/{$usuarioId}/cerrar-sesion/{$tokenId}")->assertRedirect("/panel/cuentas/clientes/{$clienteId}");
    $this->post("/panel/cuentas/clientes/{$usuarioId}/cerrar-sesion/{$tokenId}")->assertRedirect("/panel/cuentas/clientes/{$clienteId}");

    expect(DB::table('plt_bitacoras')->where('tabla', 'sec_tokens_dispositivo')->where('registro_id', $tokenId)->count())->toBe(1);
});

/*
 * F8 (ADR 0096, punto 3): la empresa de referencia opcional que declaró la persona, distinta de la
 * razón social. `slfCliente()` usa el caso de uso del alta a mano, que no la recibe todavía (la
 * recibe el registro por celular de las dos apps, PR #653): se fija directo en el modelo, como lo
 * haría esa alta.
 */
test('la ficha de un cliente muestra su empresa de referencia opcional, con «Sin dato» si no la declaró', function () {
    [$clienteId] = slfCliente('Luis Antelo', '71112231');
    Cliente::query()->where('id', $clienteId)->update(['empresa' => 'Agropecuaria Los Andes']);

    [$clienteSinEmpresaId] = slfCliente('Ana Flores', '71112232');

    $this->get("/panel/cuentas/clientes/{$clienteId}")
        ->assertOk()
        ->assertSee('Agropecuaria Los Andes');

    $this->get("/panel/cuentas/clientes/{$clienteSinEmpresaId}")
        ->assertOk()
        ->assertSee(__('solicitudes.clientes.sin_dato'));
});

test('la cola de Clientes encuentra por la empresa, junto a la búsqueda por persona, sin romper esta última', function () {
    [, $usuarioA] = slfCliente('Luis Antelo', '71112233');
    Cliente::query()->where('usuario_id', $usuarioA)->update(['empresa' => 'Agropecuaria Los Andes']);
    slfCliente('Ana Flores', '71112234');

    $this->get('/panel/cuentas/clientes?'.http_build_query(['q' => 'Agropecuaria']))
        ->assertOk()
        ->assertSee('Luis Antelo')
        ->assertDontSee('Ana Flores');

    $this->get('/panel/cuentas/clientes?'.http_build_query(['q' => 'Ana Flores']))
        ->assertOk()
        ->assertSee('Ana Flores')
        ->assertDontSee('Luis Antelo');
});
