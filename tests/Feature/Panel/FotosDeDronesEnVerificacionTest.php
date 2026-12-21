<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;

/*
 * Verificación › Fotos de drones (ADR 0096, F2b y F4): la cola de las fotos de todos los drones con los permisos reales
 * del rol activo. Quien solo ve (`verificacion.foto_dron.ver`) lista pero no revisa; quien revisa
 * (`verificacion.foto_dron.revisar`) aprueba, o rechaza con motivo, y vuelve a la bandeja.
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
        'create_flo_drones_table',
        'create_flo_dron_fotos_table',
    ]);

    foreach (['flo_dron_fotos', 'flo_drones', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_usuarios', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();

    $lector = SecRole::query()->create(['name' => 'lector', 'description' => 'Rol de prueba', 'ambito' => 'panel', 'state' => true]);
    DB::table('sec_rol_permisos')->insert(['rol_id' => $lector->id, 'permiso_id' => DB::table('sec_permisos')->where('code', 'verificacion.foto_dron.ver')->value('id'), 'created_at' => now(), 'updated_at' => now()]);

    $this->admin = fdvCuentaPanel('ana.panel', 'administrador');
    $this->lector = fdvCuentaPanel('leo.panel', 'lector');

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([8 => new DatosProveedor(8, 80, 'tercero', 'Drones Ocho', 'aprobado')]));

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

    DB::table('flo_drones')->insert([
        'id' => 2, 'dueno_proveedor_id' => 8, 'operador_proveedor_id' => 8, 'marca' => 'XAG', 'modelo' => 'P100',
        'capacidad_tanque_l' => '40.00', 'estado' => 'pendiente', 'origen' => 'app', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->fotoId = DB::table('flo_dron_fotos')->insertGetId([
        'dron_id' => 2, 'archivo' => 'drones/2/fotos/a.jpg', 'estado' => 'en_revision', 'created_at' => now(), 'updated_at' => now(),
    ]);
});

function fdvCuentaPanel(string $username, string $rol): SecUser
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

function fdvEntrar(object $prueba, SecUser $cuenta, string $rol): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', $rol)->value('id')]);
}

it('manda al login a quien no tiene sesión del panel', function (string $metodo, string $ruta) {
    $this->call($metodo, $ruta)->assertRedirect();
})->with([
    ['GET', '/panel/verificacion/fotos-de-drones'],
    ['POST', '/panel/verificacion/fotos-de-drones/1/revisar'],
]);

it('lista las fotos con su dron y su dueño, y filtra por estado', function () {
    fdvEntrar($this, $this->admin, 'administrador');

    $this->get('/panel/verificacion/fotos-de-drones')->assertOk()->assertSee('XAG P100')->assertSee('Drones Ocho')->assertSee('En revisión');
    $this->get('/panel/verificacion/fotos-de-drones?estado=aprobada')->assertOk()->assertDontSee('XAG P100')->assertSee('Ninguna foto coincide');
});

it('quien solo ve lista la bandeja pero no revisa', function () {
    fdvEntrar($this, $this->lector, 'lector');

    $this->get('/panel/verificacion/fotos-de-drones')->assertOk()->assertSee('XAG P100');
    $this->post("/panel/verificacion/fotos-de-drones/{$this->fotoId}/revisar", ['decision' => 'aprobar'])->assertForbidden();

    expect(DB::table('flo_dron_fotos')->where('id', $this->fotoId)->value('estado'))->toBe('en_revision');
});

it('rechazar pide motivo y aprobar vuelve a la bandeja con la foto aprobada', function () {
    fdvEntrar($this, $this->admin, 'administrador');
    $bandeja = '/panel/verificacion/fotos-de-drones?estado=en_revision';

    $this->from($bandeja)->post("/panel/verificacion/fotos-de-drones/{$this->fotoId}/revisar", ['decision' => 'rechazar'])
        ->assertRedirect($bandeja)->assertSessionHasErrors('motivo');

    $this->from($bandeja)->post("/panel/verificacion/fotos-de-drones/{$this->fotoId}/revisar", ['decision' => 'aprobar'])
        ->assertRedirect($bandeja)->assertSessionHas('estado', 'Aprobaste la foto.');

    expect(DB::table('flo_dron_fotos')->where('id', $this->fotoId)->value('estado'))->toBe('aprobada');
});
