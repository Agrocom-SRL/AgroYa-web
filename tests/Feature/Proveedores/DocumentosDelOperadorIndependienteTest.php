<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;

/*
 * Un proveedor independiente es su propio operador (ADR 0028): la app operador sube su selfie y su cédula
 * con `sujeto_tipo: 'proveedor'` (el id que entrega su propio `GET /api/proveedores/mi`), pero la ficha única
 * del panel (F5, #647) aprueba y muestra al mismo independiente por el sujeto `operador`. Antes de este
 * arreglo esos documentos no contaban para ese sujeto y la aprobación quedaba bloqueada con
 * `DocumentosIncompletos` aunque la persona ya había subido las tres fotos — la misma persona, sin importar
 * bajo cuál de los dos sujetos quedó cada documento ({@see \App\Dominios\Proveedores\Aplicacion\SujetosEquivalentes}).
 */

beforeEach(function () {
    app()->setLocale('es');
    $this->withoutVite();

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_menus_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_versiones_a_prv_documentos',
        'create_prv_cambios_estado_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_flo_dron_fotos_table',
        'create_flo_dron_cambios_estado_table',
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sec_aceptaciones_table',
        'create_sec_eliminaciones_table',
        'create_neg_preferencias_table',
    ]);

    foreach (['ver_documentos', 'prv_cambios_estado', 'flo_equipos', 'flo_drones', 'prv_operadores', 'prv_proveedores', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_usuarios', 'sec_roles', 'sec_menus', 'sec_tokens_dispositivo', 'ntf_dispositivos', 'sec_aceptaciones', 'sec_eliminaciones', 'ntf_preferencias_avisos', 'neg_preferencias'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();

    $this->admin = fdiCuentaPanel('ana.panel', 'administrador');

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return $request->user('interno')?->tienePermisoEnRol($codigoPermiso, (int) $request->session()->get('sec_rol_activo_id')) ?? false;
        }

        public function cascara(Request $request): array
        {
            return [
                'menu' => [], 'roles' => collect(), 'rolActivoId' => (int) $request->session()->get('sec_rol_activo_id'),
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

    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class]);
});

function fdiCuentaPanel(string $username, string $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => 'panel', 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert([
        'usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return SecUser::query()->findOrFail($id);
}

function fdiEntrar(object $prueba, SecUser $cuenta, string $rol): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', $rol)->value('id')]);
}

/** Proveedor independiente `pendiente`, con su único operador (el titular), también `pendiente`. */
function fdiIndependientePendiente(int $usuarioId = 701, string $razonSocial = 'Juana Mamani'): array
{
    $ahora = now();
    $proveedorId = DB::table('prv_proveedores')->insertGetId([
        'usuario_titular_id' => $usuarioId, 'tipo' => 'independiente', 'razon_social' => $razonSocial,
        'documento_fiscal' => '1234567', 'telefono' => '+59170099887', 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    $operadorId = DB::table('prv_operadores')->insertGetId([
        'proveedor_id' => $proveedorId, 'usuario_id' => $usuarioId, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return [$proveedorId, $operadorId, $usuarioId];
}

/** Empresa (tercero) pendiente, con un operador vinculado — no tiene fila de proveedor propia. */
function fdiEmpresaConOperador(int $usuarioIdOperador = 801, string $razonSocial = 'Fumigaciones Oriente SRL'): array
{
    $ahora = now();
    $proveedorId = DB::table('prv_proveedores')->insertGetId([
        'usuario_titular_id' => null, 'tipo' => 'tercero', 'razon_social' => $razonSocial,
        'documento_fiscal' => '7654321', 'telefono' => null, 'estado' => 'aprobado', 'aprobado_en' => $ahora,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    $operadorId = DB::table('prv_operadores')->insertGetId([
        'proveedor_id' => $proveedorId, 'usuario_id' => $usuarioIdOperador, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return [$proveedorId, $operadorId, $usuarioIdOperador];
}

/** Un documento `aprobado` y vigente de un sujeto, como lo deja la app tras subirlo y que un administrador lo apruebe. */
function fdiDocumentoAprobado(string $sujetoTipo, int $sujetoId, string $tipo, int $subidoPor): void
{
    $ahora = now();
    DB::table('ver_documentos')->insert([
        'sujeto_tipo' => $sujetoTipo, 'sujeto_id' => $sujetoId, 'tipo' => $tipo, 'pagina' => 1,
        'origen_subida' => 'usuario', 'archivo_ref' => "documentos/{$sujetoTipo}-{$sujetoId}-{$tipo}.jpg",
        'mime' => 'image/jpeg', 'bytes' => 1024, 'estado' => 'aprobado', 'subido_por' => $subidoPor,
        'revisado_por' => $subidoPor, 'revisado_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

it('aprueba al operador independiente cuyos documentos quedaron subidos como proveedor', function () {
    fdiEntrar($this, $this->admin, 'administrador');
    [$proveedorId, $operadorId, $usuarioId] = fdiIndependientePendiente();

    foreach (['selfie', 'cedula_anverso', 'cedula_reverso'] as $tipo) {
        fdiDocumentoAprobado('proveedor', $proveedorId, $tipo, $usuarioId);
    }

    // La ficha ya no dice que faltan documentos: los cuenta aunque estén bajo el sujeto `proveedor`.
    // (La ficha ya no muestra un KPI "Documentos" — decisión del dueño, 2026-12-22 — así que la completitud
    // se comprueba por la ausencia del aviso de faltantes y de lo que «Aprobar todo» daría por faltante.)
    $this->get("/panel/cuentas/operadores/{$operadorId}")
        ->assertOk()
        ->assertDontSee(Str::before(__('proveedores.documentos.faltantes'), ':documentos'), false)
        ->assertSee(__('aprobacion.total.boton'));

    $this->post("/panel/cuentas/operadores/{$operadorId}/resolver", ['accion' => 'aprobar'])
        ->assertRedirect("/panel/cuentas/operadores/{$operadorId}")
        ->assertSessionHasNoErrors();

    expect(DB::table('prv_operadores')->where('id', $operadorId)->value('estado'))->toBe('aprobado');
});

it('aprueba sin documentos a un operador de una empresa y lo deja verificado por la oficina (ADR 0103)', function () {
    fdiEntrar($this, $this->admin, 'administrador');
    [, $operadorId] = fdiEmpresaConOperador();

    $this->post("/panel/cuentas/operadores/{$operadorId}/resolver", ['accion' => 'aprobar'])
        ->assertRedirect("/panel/cuentas/operadores/{$operadorId}")
        ->assertSessionHasNoErrors();

    $operador = DB::table('prv_operadores')->where('id', $operadorId)->first();
    expect($operador->estado)->toBe('aprobado')->and($operador->verificada_por_oficina_en)->not->toBeNull();
});
