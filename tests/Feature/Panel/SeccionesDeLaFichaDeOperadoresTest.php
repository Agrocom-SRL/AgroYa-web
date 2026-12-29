<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Negociacion\Aplicacion\PreferenciasDeAviso;
use App\Dominios\Seguridad\Aplicacion\GestionarContactosDeReferencia;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;

/*
 * Secciones de F6 (ADR 0096) montadas en la ficha única de Operadores (F5, #647): las mismas cuatro
 * secciones que #648 creó y montó en Clientes —dispositivos y sesiones con cierre auditado, términos
 * aceptados, eliminación de cuenta y notificaciones y disponibilidad— con los componentes compartidos
 * de resources/views/components/organisms/cuentas (ninguna vista de un módulo incluye la de otro:
 * AcoplamientoEntreModulosTest). «Notificaciones y disponibilidad» suma, solo para el operador, si
 * quiere nuevas solicitudes y sus hectáreas mínimas (ADR 0096: «del operador, además, disponibilidad y
 * filtros»). Dispositivos, términos y eliminación piden su propio permiso de lectura
 * (`seguridad.sesion.ver`, distinto de `proveedores.operador.ver` que abre la ficha), y el cierre de
 * sesión (`POST /panel/cuentas/operadores/{usuarioId}/cerrar-sesion/{tokenId}`) usa el mismo contrato
 * que `ClientesController::cerrarSesion()`.
 */

const SFO_OFICINA = 901;

/** @var list<string> permisos que concede la autorización de la prueba */
function sfoPermisos(?array $nuevos = null): array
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

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
        'create_flo_drones_table', 'create_flo_dron_fotos_table',
        'create_flo_equipos_table',
        // F6 (#648): `create_neg_preferencias_table` arrastra `create_ntf_preferencias_avisos_table`
        // y su migración de silencio (ver Esquema::migrar()).
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sec_aceptaciones_table',
        'create_sec_eliminaciones_table',
        'create_neg_preferencias_table',
    ]);

    foreach ([
        'plt_bitacoras', 'prv_cambios_estado', 'ver_documentos', 'flo_equipos', 'flo_drones',
        'prv_operadores', 'prv_proveedores', 'sec_usuarios',
        'sec_tokens_dispositivo', 'ntf_dispositivos', 'sec_aceptaciones', 'sec_eliminaciones',
        'ntf_preferencias_avisos', 'neg_preferencias',
    ] as $tabla) {
        DB::table($tabla)->delete();
    }

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, sfoPermisos(), true);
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

    sfoPermisos(['proveedores.operador.ver', 'proveedores.proveedor.ver', 'seguridad.sesion.ver', 'seguridad.sesion.cerrar']);

    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class, ExigirCambioDeContrasena::class]);
    $this->actingAs((new SecUser)->forceFill(['id' => SFO_OFICINA, 'name' => 'Oficina']), 'interno');
});

/**
 * Proveedor independiente aprobado, con su único operador (el titular) — misma cuenta, mismo
 * `usuario_id` para las dos máquinas de estado (F5, #647).
 *
 * @return array{0: int, 1: int} [proveedorId, operadorId]
 */
function sfoIndependiente(int $usuarioId, string $razonSocial = 'Rosa Condori'): array
{
    $ahora = now();
    $proveedorId = DB::table('prv_proveedores')->insertGetId([
        'usuario_titular_id' => $usuarioId, 'tipo' => 'independiente', 'razon_social' => $razonSocial,
        'documento_fiscal' => (string) (7000000 + $usuarioId), 'telefono' => '+59170011223', 'estado' => 'aprobado',
        'aprobado_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    $operadorId = DB::table('prv_operadores')->insertGetId([
        'proveedor_id' => $proveedorId, 'usuario_id' => $usuarioId,         'estado' => 'aprobado', 'aprobado_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return [$proveedorId, $operadorId];
}

function sfoToken(int $usuarioId, string $nombreDispositivo, bool $revocado = false): int
{
    $ahora = now();

    return DB::table('sec_tokens_dispositivo')->insertGetId([
        'usuario_id' => $usuarioId, 'rol_id' => 1, 'uuid_dispositivo' => (string) Str::uuid(),
        'nombre_dispositivo' => $nombreDispositivo, 'token' => hash('sha256', (string) Str::random(40)),
        'created_at' => $ahora, 'updated_at' => $ahora, 'deleted_at' => $revocado ? $ahora : null,
    ]);
}

function sfoAceptacion(int $usuarioId, string $documento = 'terminos'): void
{
    DB::table('sec_aceptaciones')->insert([
        'usuario_id' => $usuarioId, 'documento' => $documento, 'version' => '1.0', 'aceptado_en' => now(), 'app' => 'operador',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('con el permiso de ver sesiones, la ficha muestra dispositivos y eliminación (sin términos aceptados: decisión del dueño, 2026-12-22)', function () {
    [, $operadorId] = sfoIndependiente(601, 'Rosa Condori');
    sfoToken(601, 'Moto G84 de Rosa');
    sfoAceptacion(601);
    DB::table('sec_eliminaciones')->insert([
        'usuario_id' => 601, 'tipo_cuenta' => 'operador', 'origen' => 'app', 'estado' => 'solicitada',
        'solicitada_en' => now(), 'ejecutar_desde' => now()->addDays(30), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get("/panel/cuentas/operadores/{$operadorId}")
        ->assertOk()
        ->assertSee(__('solicitudes.cuentas.seccion_dispositivos'))
        ->assertSee('Moto G84 de Rosa')
        ->assertDontSee(__('solicitudes.cuentas.seccion_terminos'))
        ->assertSee(__('solicitudes.cuentas.seccion_eliminacion'));
});

test('sin el permiso de ver sesiones, la ficha no muestra dispositivos ni eliminación', function () {
    [, $operadorId] = sfoIndependiente(602, 'Beto Mamani');
    sfoToken(602, 'iPhone de Beto, único en la prueba');
    sfoAceptacion(602);

    sfoPermisos(['proveedores.operador.ver', 'proveedores.proveedor.ver']);

    $this->get("/panel/cuentas/operadores/{$operadorId}")
        ->assertOk()
        ->assertDontSee('iPhone de Beto, único en la prueba')
        ->assertDontSee(__('solicitudes.cuentas.seccion_dispositivos'))
        ->assertDontSee(__('solicitudes.cuentas.seccion_terminos'))
        ->assertDontSee(__('solicitudes.cuentas.seccion_eliminacion'));
});

test('la ficha de un operador no muestra las sesiones ni los términos de otra cuenta', function () {
    sfoIndependiente(603, 'Operador A');
    [, $operadorB] = sfoIndependiente(604, 'Operador B');
    sfoToken(603, 'Dispositivo exclusivo de A');
    sfoToken(604, 'Dispositivo exclusivo de B');

    $this->get("/panel/cuentas/operadores/{$operadorB}")
        ->assertOk()
        ->assertSee('Dispositivo exclusivo de B')
        ->assertDontSee('Dispositivo exclusivo de A');
});

test('cerrar una sesión la revoca con borrado lógico y deja registro en la bitácora', function () {
    [, $operadorId] = sfoIndependiente(605, 'Rosa Condori');
    $tokenId = sfoToken(605, 'Moto G84');

    $this->post("/panel/cuentas/operadores/605/cerrar-sesion/{$tokenId}")
        ->assertRedirect("/panel/cuentas/operadores/{$operadorId}")
        ->assertSessionHas('estado', __('seguridad.sesion.cerrada'));

    $token = DB::table('sec_tokens_dispositivo')->where('id', $tokenId)->first();
    expect($token->deleted_at)->not->toBeNull()
        ->and((int) $token->updated_by)->toBe(SFO_OFICINA);

    // Soft delete, nunca DELETE físico (invariante 8 de CLAUDE.md): la fila sigue en la tabla.
    expect(DB::table('sec_tokens_dispositivo')->where('id', $tokenId)->count())->toBe(1);

    $registro = DB::table('plt_bitacoras')->where('tabla', 'sec_tokens_dispositivo')->where('registro_id', $tokenId)->where('accion', 'eliminado')->first();
    expect($registro)->not->toBeNull()
        ->and((int) $registro->usuario_id)->toBe(SFO_OFICINA);
});

test('cerrar una sesión sin el permiso responde 403 y no la revoca', function () {
    sfoIndependiente(606, 'Rosa Condori');
    $tokenId = sfoToken(606, 'Moto G84');

    sfoPermisos(['proveedores.operador.ver', 'seguridad.sesion.ver']);

    $this->post("/panel/cuentas/operadores/606/cerrar-sesion/{$tokenId}")->assertForbidden();

    expect(DB::table('sec_tokens_dispositivo')->where('id', $tokenId)->value('deleted_at'))->toBeNull();
});

test('un token que no pertenece a ese usuario responde 404 y no se revoca', function () {
    sfoIndependiente(607, 'Operador A');
    sfoIndependiente(608, 'Operador B');
    $tokenDeA = sfoToken(607, 'Dispositivo de A');

    // El token es de 607; se intenta revocar pasando el usuarioId de 608 en la URL.
    $this->post("/panel/cuentas/operadores/608/cerrar-sesion/{$tokenDeA}")->assertNotFound();

    expect(DB::table('sec_tokens_dispositivo')->where('id', $tokenDeA)->value('deleted_at'))->toBeNull();
});

test('cerrar dos veces la misma sesión no es un error y no duplica la bitácora', function () {
    [, $operadorId] = sfoIndependiente(609, 'Rosa Condori');
    $tokenId = sfoToken(609, 'Moto G84');

    $this->post("/panel/cuentas/operadores/609/cerrar-sesion/{$tokenId}")->assertRedirect("/panel/cuentas/operadores/{$operadorId}");
    $this->post("/panel/cuentas/operadores/609/cerrar-sesion/{$tokenId}")->assertRedirect("/panel/cuentas/operadores/{$operadorId}");

    expect(DB::table('plt_bitacoras')->where('tabla', 'sec_tokens_dispositivo')->where('registro_id', $tokenId)->count())->toBe(1);
});

test('un usuario_id que no es ninguna cuenta de operador responde 404 al cerrar sesión', function () {
    sfoIndependiente(610, 'Rosa Condori');
    $tokenId = sfoToken(610, 'Moto G84');

    $this->post("/panel/cuentas/operadores/999999/cerrar-sesion/{$tokenId}")->assertNotFound();

    expect(DB::table('sec_tokens_dispositivo')->where('id', $tokenId)->value('deleted_at'))->toBeNull();
});

test('la ficha muestra la disponibilidad en un badge junto al nombre y las hectáreas mínimas del operador en notificaciones', function () {
    [, $operadorId] = sfoIndependiente(611, 'Rosa Condori');
    app(PreferenciasDeAviso::class)->guardar(611, ['nuevas_solicitudes' => ['activo' => false, 'hectareas_minimas' => '12.5000']]);

    $this->get("/panel/cuentas/operadores/{$operadorId}")
        ->assertOk()
        ->assertSee(__('proveedores.operadores.seccion_notificaciones'))
        ->assertSee(__('solicitudes.cuentas.operador_no_disponible'))
        ->assertSee('12.5000 ha', false);
});

test('la ficha del operador muestra sus contactos de referencia junto a las tarjetas de sus drones', function () {
    [$proveedorId, $operadorId] = sfoIndependiente(609, 'Dora Rocha');
    app(GestionarContactosDeReferencia::class)->agregar(609, ['nombre' => 'Marta Villca', 'telefono' => '71112237']);
    DB::table('flo_drones')->insert(['dueno_proveedor_id' => $proveedorId, 'operador_proveedor_id' => $proveedorId, 'marca' => 'DJI', 'modelo' => 'T40', 'capacidad_tanque_l' => '40.00', 'estado' => 'aprobado', 'origen' => 'panel', 'created_at' => now(), 'updated_at' => now()]);
    sfoPermisos(['proveedores.operador.ver', 'proveedores.proveedor.ver', 'flota.dron.ver']);

    $this->get("/panel/cuentas/operadores/{$operadorId}")
        ->assertOk()
        ->assertSee(__('seguridad.contactos_referencia.titulo'))
        ->assertSee('Marta Villca')
        ->assertSee('ag-tarjeta-relacion', false)
        ->assertSee('DJI T40');
});
