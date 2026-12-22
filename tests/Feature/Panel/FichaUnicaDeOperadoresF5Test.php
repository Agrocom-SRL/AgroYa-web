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
use Tests\Soporte\Esquema;

/*
 * Fase 5 de la reorganización del panel (ADR 0096): el ítem "Proveedores" desaparece del menú y la
 * ficha única de Operadores absorbe la del proveedor — una fila por cuenta de la app operador, sin
 * duplicar al independiente. Las rutas GET de Proveedores redirigen con 301 a la ficha del operador
 * titular (o al encargado de la empresa, o a la cola filtrada si no hay ninguno).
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
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        // F6 (ADR 0096, #648): la ficha ahora monta también dispositivos y sesiones, términos aceptados,
        // eliminación y notificaciones/disponibilidad; `create_neg_preferencias_table` arrastra
        // `create_ntf_preferencias_avisos_table` y su migración de silencio (ver Esquema::migrar()).
        'create_sec_tokens_dispositivo_table',
        'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos',
        'create_sec_aceptaciones_table',
        'create_sec_eliminaciones_table',
        'create_neg_preferencias_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'flo_equipos', 'flo_drones', 'prv_operadores', 'prv_proveedores', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_usuarios', 'sec_roles', 'sec_menus', 'sec_tokens_dispositivo', 'ntf_dispositivos', 'sec_aceptaciones', 'sec_eliminaciones', 'ntf_preferencias_avisos', 'neg_preferencias'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();

    // Un rol del panel que solo ve operadores, sin ver proveedores (para el 403 de la sección absorbida).
    $lector = SecRole::query()->create(['name' => 'lector', 'description' => 'Rol de prueba', 'ambito' => 'panel', 'state' => true]);
    DB::table('sec_rol_permisos')->insert(['rol_id' => $lector->id, 'permiso_id' => DB::table('sec_permisos')->where('code', 'proveedores.operador.ver')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

    $this->admin = fuoCuentaPanel('ana.panel', 'administrador');
    $this->lector = fuoCuentaPanel('leo.panel', 'lector');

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

function fuoCuentaPanel(string $username, string $rol): SecUser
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

function fuoEntrar(object $prueba, SecUser $cuenta, string $rol): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', $rol)->value('id')]);
}

/**
 * Proveedor independiente aprobado, con su único operador (el titular). `$empresa` es la de
 * referencia opcional que declaró al registrarse (ADR 0096, punto 3); `null` si no la declaró.
 */
function fuoIndependiente(int $usuarioId = 501, string $razonSocial = 'Rosa Condori', ?string $empresa = null, string $documentoFiscal = '7654321'): array
{
    $ahora = now();
    $proveedorId = DB::table('prv_proveedores')->insertGetId([
        'usuario_titular_id' => $usuarioId, 'tipo' => 'independiente', 'razon_social' => $razonSocial,
        'empresa' => $empresa,
        'documento_fiscal' => $documentoFiscal, 'telefono' => '+59170011223', 'estado' => 'aprobado',
        'aprobado_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    $operadorId = DB::table('prv_operadores')->insertGetId([
        'proveedor_id' => $proveedorId, 'usuario_id' => $usuarioId,         'estado' => 'aprobado', 'aprobado_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return [$proveedorId, $operadorId];
}

/** Empresa (tercero) pendiente, con un operador vinculado (sin titular propio). */
function fuoEmpresaConOperador(int $usuarioIdOperador = 601, string $razonSocial = 'Drones Oriente SRL'): array
{
    $ahora = now();
    $proveedorId = DB::table('prv_proveedores')->insertGetId([
        'usuario_titular_id' => null, 'tipo' => 'tercero', 'razon_social' => $razonSocial,
        'documento_fiscal' => '1122334', 'telefono' => null, 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    $operadorId = DB::table('prv_operadores')->insertGetId([
        'proveedor_id' => $proveedorId, 'usuario_id' => $usuarioIdOperador,         'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return [$proveedorId, $operadorId];
}

/** Empresa (tercero) recién dada de alta, todavía sin ningún operador cargado. */
function fuoEmpresaSinOperador(string $razonSocial = 'Fumigaciones del Valle'): int
{
    $ahora = now();

    return DB::table('prv_proveedores')->insertGetId([
        'usuario_titular_id' => null, 'tipo' => 'tercero', 'razon_social' => $razonSocial,
        'documento_fiscal' => '9988776', 'telefono' => null, 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

it('el listado de Operadores lista una fila por cuenta, con la razón social y el estado del proveedor', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    [$proveedorId] = fuoIndependiente(501, 'Rosa Condori');
    fuoEmpresaConOperador(601, 'Drones Oriente SRL');

    $this->get('/panel/cuentas/operadores')
        ->assertOk()
        ->assertSee('Rosa Condori')
        ->assertSee('Drones Oriente SRL')
        ->assertSee('Aprobado')
        ->assertSee('Pendiente');
});

it('la ficha del operador independiente absorbe los datos del proveedor, sin una segunda máquina de aprobación', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    [$proveedorId, $operadorId] = fuoIndependiente(501, 'Rosa Condori');

    // ADR 0096 punto 2: con las dos filas en el mismo estado ("aprobado"), la ficha no ofrece una segunda
    // máquina de aprobación para el proveedor ni ningún aviso al respecto (el aviso «esta persona es su
    // propio proveedor» se quitó: el concepto de proveedor ya no es visible — decisión del dueño, 2026-12-22).
    $this->get("/panel/cuentas/operadores/{$operadorId}")
        ->assertOk()
        ->assertSee('Rosa Condori')
        ->assertDontSee('7654321') // el documento fiscal ya no se muestra: el operador es una persona
        ->assertDontSee(__('proveedores.proveedores.aprobacion_desparejo', [
            'estadoProveedor' => __('aprobacion.estado.aprobado'),
            'estadoOperador' => __('aprobacion.estado.aprobado'),
        ]));
});

it('la ficha avisa cuando el independiente quedó desparejo entre su proveedor y su operador', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    // El bug corregido en #658: el proveedor se aprobó por su cuenta y el operador se quedó "pendiente".
    [$proveedorId, $operadorId] = fuoIndependiente(501, 'Rosa Condori');
    DB::table('prv_operadores')->where('id', $operadorId)->update(['estado' => 'pendiente', 'aprobado_en' => null]);

    $this->get("/panel/cuentas/operadores/{$operadorId}")
        ->assertOk()
        ->assertSee(__('proveedores.proveedores.aprobacion_desparejo', [
            'estadoProveedor' => __('aprobacion.estado.aprobado'),
            'estadoOperador' => __('aprobacion.estado.pendiente'),
        ]));
});

it('la ficha de un operador registrado con el modelo anterior de empresa sigue abriendo con su nombre', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    [$proveedorId, $operadorId] = fuoEmpresaConOperador(601, 'Drones Oriente SRL');
    $otroOperadorId = DB::table('prv_operadores')->insertGetId([
        'proveedor_id' => $proveedorId, 'usuario_id' => 602, 'estado' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->get("/panel/cuentas/operadores/{$operadorId}")
        ->assertOk()
        ->assertSee('Drones Oriente SRL');
});

it('la ficha del operador independiente muestra su empresa de referencia opcional, con «Sin dato» si no la declaró (ADR 0096, punto 3)', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    [, $conEmpresaId] = fuoIndependiente(501, 'Rosa Condori', 'Agroservicios del Sur', '7654321');
    [, $sinEmpresaId] = fuoIndependiente(502, 'Beto Mamani', null, '7654322');

    $this->get("/panel/cuentas/operadores/{$conEmpresaId}")
        ->assertOk()
        ->assertSee('Agroservicios del Sur');

    $this->get("/panel/cuentas/operadores/{$sinEmpresaId}")
        ->assertOk()
        ->assertSee(__('proveedores.sin_dato'));
});

it('la cola de Operadores encuentra por la empresa, junto a la búsqueda por persona (ADR 0096, punto 3)', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    fuoIndependiente(501, 'Rosa Condori', 'Agroservicios del Sur');
    fuoEmpresaConOperador(601, 'Drones Oriente SRL');

    $this->get('/panel/cuentas/operadores?'.http_build_query(['q' => 'Agroservicios']))
        ->assertOk()
        ->assertSee('Rosa Condori')
        ->assertDontSee('Drones Oriente SRL');

    $this->get('/panel/cuentas/operadores?'.http_build_query(['q' => 'Drones Oriente']))
        ->assertOk()
        ->assertSee('Drones Oriente SRL')
        ->assertDontSee('Rosa Condori');

    // La búsqueda por persona sigue intacta: no se rompió al sumar la de empresa.
    $this->get('/panel/cuentas/operadores?'.http_build_query(['q' => 'Rosa Condori']))
        ->assertOk()
        ->assertSee('Rosa Condori')
        ->assertDontSee('Drones Oriente SRL');
});

it('un id de operador inexistente responde 404', function () {
    fuoEntrar($this, $this->admin, 'administrador');

    $this->get('/panel/cuentas/operadores/999999')->assertNotFound();
});

it('sin el permiso de ver operadores responde 403 al listado y a la ficha', function () {
    [, $operadorId] = fuoIndependiente();
    fuoEntrar($this, $this->lector, 'lector');
    DB::table('sec_rol_permisos')->where('rol_id', SecRole::query()->where('name', 'lector')->value('id'))->delete();

    $this->get('/panel/cuentas/operadores')->assertForbidden();
    $this->get("/panel/cuentas/operadores/{$operadorId}")->assertForbidden();
});

it('redirige GET /panel/cuentas/proveedores/{id} a la ficha del operador titular con 301', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    [$proveedorId, $operadorId] = fuoIndependiente();

    $this->get("/panel/cuentas/proveedores/{$proveedorId}")
        ->assertStatus(301)
        ->assertRedirect("/panel/cuentas/operadores/{$operadorId}");
});

it('redirige la ficha de una empresa al operador vinculado cuando no tiene titular propio', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    [$proveedorId, $operadorId] = fuoEmpresaConOperador();

    $this->get("/panel/cuentas/proveedores/{$proveedorId}")
        ->assertStatus(301)
        ->assertRedirect("/panel/cuentas/operadores/{$operadorId}");
});

it('redirige a la cola de operadores filtrada por la empresa si todavía no tiene ningún operador', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    $proveedorId = fuoEmpresaSinOperador();

    $this->get("/panel/cuentas/proveedores/{$proveedorId}")
        ->assertStatus(301)
        ->assertRedirect("/panel/cuentas/operadores?proveedor={$proveedorId}");
});

it('la cola de operadores filtrada por una empresa sin operadores la muestra en cuanto exista uno', function () {
    fuoEntrar($this, $this->admin, 'administrador');
    $proveedorId = fuoEmpresaSinOperador('Fumigaciones del Valle');

    $this->get("/panel/cuentas/operadores?proveedor={$proveedorId}")
        ->assertOk()
        ->assertSee(__('proveedores.operadores.filtro_empresa', ['empresa' => 'Fumigaciones del Valle']));
});

it('un id de proveedor inexistente responde 404 antes de redirigir', function () {
    fuoEntrar($this, $this->admin, 'administrador');

    $this->get('/panel/cuentas/proveedores/999999')->assertNotFound();
});

it('redirige GET /panel/cuentas/proveedores (el listado) a la cola de Operadores con 301', function () {
    fuoEntrar($this, $this->admin, 'administrador');

    $this->get('/panel/cuentas/proveedores')
        ->assertStatus(301)
        ->assertRedirect('/panel/cuentas/operadores');
});

it('el menú no expone Proveedores como ítem visible: una instalación nueva ya no lo siembra', function () {
    // F5: el seeder ya no crea el ítem Proveedores (ni vivo ni soft-deletado) en una base que recién se siembra.
    $proveedoresItem = DB::table('sec_menus')->where('label', 'menu.cuentas.items.proveedores')->first();

    expect($proveedoresItem)->toBeNull();
});
