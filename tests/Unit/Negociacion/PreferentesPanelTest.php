<?php

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Dominio\TipoUsuario;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecRole;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Solicitudes\Contratos\LecturaCultivos;
use App\Dominios\Solicitudes\Contratos\LecturaParaPreferentes;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use Database\Seeders\Catalogo\SecMenuSeeder;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/* La pantalla de solicitudes preferentes (ADR 0120): permiso propio, guardado, bitácora, encendido y «Ver efecto». */

uses(TestCase::class);

beforeEach(function () {
    $this->withoutVite();

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_plt_configuraciones_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_menus_table',
    ]);

    (new SeguridadSeeder)->run();
    (new SecMenuSeeder)->run();
    SecRole::query()->create(['name' => 'supervisor', 'description' => 'Rol de prueba', 'ambito' => 'panel', 'state' => true]);

    app()->instance(LecturaCultivos::class, new class implements LecturaCultivos
    {
        public function activos(): array
        {
            return [['id' => 1, 'nombre' => 'Soya', 'categoria' => 'cultivo']];
        }
    });
    app()->instance(LecturaUbicaciones::class, new class implements LecturaUbicaciones
    {
        public function catalogo(): array
        {
            return [
                ['codigo' => '05', 'nombre' => 'Potosí', 'provincias' => [['codigo' => '0501', 'nombre' => 'Tomás Frías']]],
                ['codigo' => '07', 'nombre' => 'Santa Cruz', 'provincias' => [['codigo' => '0701', 'nombre' => 'Andrés Ibáñez'], ['codigo' => '0702', 'nombre' => 'Warnes']]],
            ];
        }

        public function nombreDeDepartamento(string $codigo): ?string
        {
            return null;
        }

        public function nombreDeProvincia(string $codigo): ?string
        {
            return null;
        }

        public function provinciaEsDelDepartamento(string $departamentoCodigo, string $provinciaCodigo): bool
        {
            return true;
        }
    });
    app()->instance(LecturaParaPreferentes::class, new class implements LecturaParaPreferentes
    {
        public function limpiezas(): array
        {
            return ['limpio', 'muchos_obstaculos'];
        }

        public function publicadasDesde(DateTimeInterface $desde): iterable
        {
            return [
                ['hectareas' => '80.50', 'limpieza' => 'limpio', 'cultivo' => 'soya', 'provincia' => '0701'],
                ['hectareas' => '80.49', 'limpieza' => null, 'cultivo' => 'Soya', 'provincia' => null],
            ];
        }
    });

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

    // La sesión se queda (el rol activo vive en ella); fuera el CSRF, el rol activo y la pila de navegación.
    $this->withoutMiddleware([ValidateCsrfToken::class, ResolverRolActivo::class, RecordarOrigenNavegacion::class]);
});

function prefCuenta(string $username, string $rol): SecUser
{
    $ahora = now();
    $id = DB::table('sec_usuarios')->insertGetId([
        'name' => ucfirst($username), 'username' => $username, 'password' => 'x', 'type' => TipoUsuario::Interno->value,
        'tipo_cuenta' => 'panel', 'state' => true, 'contrasena_cambiada_en' => $ahora, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => SecRole::query()->where('name', $rol)->value('id'), 'created_at' => $ahora, 'updated_at' => $ahora]);

    return SecUser::query()->findOrFail($id);
}

/** Entra como `$usuario`, operando con su rol. */
function prefEntrar(object $prueba, SecUser $usuario, string $rol = 'administrador'): void
{
    $prueba->actingAs($usuario, 'interno');
    $prueba->withSession(['sec_rol_activo_id' => (int) SecRole::query()->where('name', $rol)->value('id')]);
}

function prefFormulario(array $cambios = []): array
{
    return [
        'minutos' => '45', 'criterios_exigidos' => '2', 'hectareas_minimas' => '80,50', 'cultivos' => ['Soya'], ...$cambios,
    ];
}

function prefValor(string $clave): ?string
{
    return app(LecturaConfiguracion::class)->valor("preferentes.{$clave}");
}

test('sin el permiso propio responde 403 y el menú solo se lo da al administrador', function () {
    prefEntrar($this, prefCuenta('op', 'supervisor'), 'supervisor');

    $this->get('/panel/configuracion/preferentes')->assertForbidden();
    $this->post('/panel/configuracion/preferentes', prefFormulario())->assertForbidden();
    $this->post('/panel/configuracion/preferentes/efecto', prefFormulario())->assertForbidden();

    $permisoId = DB::table('sec_permisos')->where('code', 'negociacion.preferentes.gestionar')->value('id');
    $roles = DB::table('sec_rol_permisos')->where('permiso_id', $permisoId)->pluck('rol_id')->all();

    expect($roles)->toBe([SecRole::query()->where('name', 'administrador')->value('id')])
        ->and(DB::table('sec_menus')->where('ruta', 'panel.preferentes.index')->value('permiso_id'))->toBe($permisoId);
});

test('guarda con coma decimal, deja la bitácora legible y no repite lo que no cambió', function () {
    prefEntrar($this, prefCuenta('admin', 'administrador'));

    $this->get('/panel/configuracion/preferentes')->assertOk()->assertSee('Solicitudes preferentes')->assertSee('Ahora está apagada');
    $this->post('/panel/configuracion/preferentes', prefFormulario(['encendida' => '1']))->assertRedirect()->assertSessionHasNoErrors();

    expect(prefValor('encendida'))->toBe('1')
        ->and(prefValor('minutos'))->toBe('45')
        ->and(prefValor('hectareas_minimas'))->toBe('80.50')
        ->and(prefValor('cultivos'))->toBe('["Soya"]');

    $bitacora = DB::table('plt_bitacoras')->where('tabla', 'plt_configuraciones');
    $alta = $bitacora->pluck('despues')->map(fn (string $fila): array => json_decode($fila, true))->keyBy('clave');
    expect($alta['preferentes.minutos']['valor'])->toBe('45');
    $filas = $bitacora->count();

    $this->post('/panel/configuracion/preferentes', prefFormulario(['encendida' => '1']));
    expect($bitacora->count())->toBe($filas);

    // Quitar las hectáreas borra su valor y queda el antes y el después.
    $this->post('/panel/configuracion/preferentes', prefFormulario(['hectareas_minimas' => '']));
    $cambio = DB::table('plt_bitacoras')->where('accion', 'actualizado')->orderByDesc('id')->get()
        ->first(fn (object $fila): bool => json_decode($fila->despues, true)['clave'] === 'preferentes.hectareas_minimas');
    expect(prefValor('hectareas_minimas'))->toBeNull()
        ->and(json_decode($cambio->antes, true)['valor'])->toBe('80.50');
});

test('no enciende con menos condiciones configuradas que las exigidas y conserva lo escrito', function () {
    prefEntrar($this, prefCuenta('admin', 'administrador'));

    $this->followingRedirects()->from('/panel/configuracion/preferentes')
        ->post('/panel/configuracion/preferentes', prefFormulario(['encendida' => '1', 'criterios_exigidos' => '3']))
        ->assertOk()->assertSee('configuraste 2 condiciones y exiges 3')->assertSee('value="45"', false);

    expect(DB::table('plt_configuraciones')->count())->toBe(0);
});

test('rechaza minutos fuera de rango, hectáreas no decimales y un cultivo que no existe', function () {
    prefEntrar($this, prefCuenta('admin', 'administrador'));

    $this->post('/panel/configuracion/preferentes', prefFormulario(['minutos' => '121', 'hectareas_minimas' => '1e3', 'cultivos' => ['Otro']]))
        ->assertSessionHasErrors(['minutos', 'hectareas_minimas', 'cultivos.0']);
});

test('ver efecto usa la regla del motor sin guardar, y un cultivo desactivado no rompe la pantalla', function () {
    prefEntrar($this, prefCuenta('admin', 'administrador'));

    $this->post('/panel/configuracion/preferentes/efecto', prefFormulario())->assertOk()
        ->assertSee('De 2 solicitudes publicadas en los últimos 90 días, 1 habrían sido preferentes.');
    expect(DB::table('plt_configuraciones')->count())->toBe(0);

    config(['negociacion.preferentes.cultivos' => '["Sorgo"]']);
    $this->get('/panel/configuracion/preferentes')->assertOk()->assertSee('Sorgo (ya no está activo)');
    $this->post('/panel/configuracion/preferentes', prefFormulario(['cultivos' => ['Sorgo']]))->assertSessionHasNoErrors();
});

test('abre solo los departamentos con provincias marcadas, pone lo marcado primero y muestra coma decimal', function () {
    prefEntrar($this, prefCuenta('admin', 'administrador'));

    $sinNada = $this->get('/panel/configuracion/preferentes')->assertSee('ninguna elegida')->getContent();
    expect(preg_match('/<details[^>]*\sopen\b/', $sinNada))->toBe(0);

    config(['negociacion.preferentes.provincias' => '["0702"]', 'negociacion.preferentes.hectareas_minimas' => '80.50']);
    $html = $this->get('/panel/configuracion/preferentes')->assertSee('1 elegida')->assertSee('value="80,50"', false)->getContent();

    expect(preg_match_all('/<details[^>]*\sopen\b/', $html))->toBe(1)
        ->and(strpos($html, 'value="0702"'))->toBeLessThan(strpos($html, 'value="0701"'))
        ->and($html)->toContain('data-ag-texto-distinto="Ahora está apagada; se encenderá al guardar"');
});
