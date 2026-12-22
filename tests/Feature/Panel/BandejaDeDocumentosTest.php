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
 * Verificación › bandeja de documentos (/panel/verificacion/documentos): con la base vacía y sin
 * filtros del usuario, el filtro por omisión («en revisión») no cuenta como filtro activo —sin
 * «Limpiar filtros»— y el vacío es el de «nada por revisar»; con un filtro del usuario sin
 * resultados, el vacío pasa a «ningún documento coincide».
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
        'create_prv_documentos_table',
        'renombra_prv_documentos_a_ver_documentos',
    ]);

    foreach (['ver_documentos', 'sec_usuario_roles', 'sec_rol_permisos', 'sec_permisos', 'sec_usuarios', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();

    $this->admin = bddCuentaPanel('ana.panel');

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

function bddCuentaPanel(string $username): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => bcrypt('Clave1234'), 'type' => 'interno',
        'tipo_cuenta' => 'panel', 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert([
        'usuario_id' => $id, 'rol_id' => DB::table('sec_roles')->where('name', 'administrador')->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return SecUser::query()->findOrFail($id);
}

function bddEntrar(object $prueba, SecUser $cuenta): void
{
    $prueba->actingAs($cuenta, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', 'administrador')->value('id')]);
}

it('sin documentos ni filtros del usuario no cuenta el filtro por omisión como activo, sin "Limpiar filtros" y con el vacío de "nada por revisar"', function () {
    bddEntrar($this, $this->admin);

    $this->get('/panel/verificacion/documentos')
        ->assertOk()
        ->assertSee('No hay documentos por revisar')
        ->assertDontSee('Limpiar filtros')
        ->assertDontSee('Ningún documento coincide');
});

it('con un filtro del usuario sin resultados el vacío es "ningún documento coincide"', function () {
    bddEntrar($this, $this->admin);

    $this->get('/panel/verificacion/documentos?q=inexistente')
        ->assertOk()
        ->assertSee('Ningún documento coincide')
        ->assertDontSee('No hay documentos por revisar');
});

it('cada pestaña enlaza a su filtro conservando el estado y la búsqueda de la URL', function () {
    bddEntrar($this, $this->admin);

    $this->get('/panel/verificacion/documentos?estado=&q=cedula')
        ->assertOk()
        ->assertSee('sujeto_tipo_tab=cliente&amp;estado=&amp;q=cedula', false)
        ->assertSee('sujeto_tipo_tab=operador&amp;estado=&amp;q=cedula', false);
});

it('una pestaña vacía dice que no hay nada por revisar y queda marcada como actual', function () {
    bddEntrar($this, $this->admin);

    $this->get('/panel/verificacion/documentos?sujeto_tipo_tab=cliente')
        ->assertOk()
        ->assertSee('No hay documentos por revisar')
        ->assertSeeInOrder(['sujeto_tipo_tab=cliente', 'aria-current="page"', 'Clientes'], false);
});
