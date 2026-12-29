<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Indicadores\Contratos\EnlaceACalificacion;
use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Indicadores\Contratos\NivelesDelIndicador;
use App\Dominios\Seguridad\Aplicacion\AnonimizarCuentaDeSeguridad;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioApp;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ResolverRolActivo;
use App\Dominios\Seguridad\Infraestructura\SeguridadServiceProvider;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Database\Seeders\Catalogo\CatalogoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/* El indicador de color sobre el esquema real (ADR 0111): hechos confirmados, guardado, filtro y orden. */

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function clienteConActividad(int $diasSinActividad, int $diasDeAlta = 400): Cliente
{
    $cuenta = SecUser::factory()->porCelular(TipoCuenta::Cliente)->create();
    DB::table('sec_usuarios')->where('id', $cuenta->id)->update(['created_at' => now()->subDays($diasDeAlta), 'ultima_actividad_en' => now()->subDays($diasSinActividad)]);
    $id = DB::table('sol_clientes')->insertGetId([
        'usuario_id' => $cuenta->id, 'nombre' => "Cliente {$cuenta->id}", 'estado' => 'aprobado',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return Cliente::query()->findOrFail($id);
}

test('un reporte sin resolver no cuenta y uno confirmado sí', function () {
    $cliente = clienteConActividad(1);
    $otro = clienteConActividad(1);
    DB::statement('PRAGMA defer_foreign_keys = ON');
    $id = DB::table('neg_reportes')->insertGetId([
        'solicitud_id' => 1, 'reportante_usuario_id' => $otro->usuario_id, 'reportante_rol' => 'proveedor', 'reportado_usuario_id' => $cliente->usuario_id,
        'objeto' => 'conversacion', 'motivo' => 'otro', 'consentimiento_lectura' => true, 'estado' => 'abierto', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $indicadores = app(IndicadoresDeCuentas::class);

    expect($indicadores->deFicha($cliente->usuario_id))->toMatchArray(['posicion' => 0, 'nivel' => 'activo', 'hechos' => []]);

    DB::table('neg_reportes')->where('id', $id)->update(['estado' => 'resuelto', 'resolucion' => 'advertencia', 'resuelto_en' => now()]);

    expect($indicadores->deFicha($cliente->usuario_id))->toMatchArray(['posicion' => -25, 'nivel' => 'atencion']);
});

test('una cuenta de revisión de las tiendas no tiene indicador', function () {
    $cliente = clienteConActividad(1);
    $correo = SecUser::query()->findOrFail($cliente->usuario_id)->email ?? 'revision@example.com';
    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['email' => $correo]);
    DB::table('sec_cuentas_revision')->insert(['correo' => $correo, 'app' => 'cliente', 'codigo' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    $indicadores = app(IndicadoresDeCuentas::class);

    expect($indicadores->deFicha($cliente->usuario_id))->toBeNull()
        ->and($indicadores->resumen()['cliente']['activo'])->toBe(0);
});

test('la tarjeta pinta el nivel en palabras y la barra', function () {
    $indicador = app(IndicadoresDeCuentas::class)->deFicha(clienteConActividad(60)->usuario_id);

    $html = (string) $this->blade('<x-organisms.semaforo-tarjeta :indicador="$indicador" />', ['indicador' => $indicador]);

    expect($html)->toContain('Poco uso')->toContain('ag-semaforo__marcador')->toContain('No cambia nada en la cuenta');
});

test('el indicador no aparece en la API de las apps', function () {
    $contrato = (string) file_get_contents(base_path('docs/api/openapi.yaml'));
    $fuentes = '';
    foreach (glob(app_path('Dominios/*/Infraestructura/Http/{Resources,Controllers/Api}/*.php'), GLOB_BRACE) ?: [] as $archivo) {
        $fuentes .= file_get_contents($archivo);
    }

    foreach (['IndicadoresDeCuentas', 'ind_posiciones', 'semaforo'] as $rastro) {
        expect($contrato.$fuentes)->not->toContain($rastro);
    }
});

test('usar la sesión registra la actividad como mucho una vez al día', function () {
    $cliente = clienteConActividad(40);
    $token = (new SecTokenDispositivo)->forceFill(['usuario_id' => $cliente->usuario_id]);
    $token->setRelation('tokenable', SecUsuarioApp::query()->findOrFail($cliente->usuario_id));
    $ultima = fn (): string => (string) DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('ultima_actividad_en');
    $registrar = new ReflectionMethod(SeguridadServiceProvider::class, 'registrarActividad');

    $registrar->invoke(null, $token);
    $primera = $ultima();
    $this->travel(2)->minutes();
    $registrar->invoke(null, $token);

    expect($primera)->toStartWith(now()->toDateString())->and($ultima())->toBe($primera);
});

test('el operador titular tiene indicador y la tarea diaria lo guarda', function () {
    $cuenta = SecUser::factory()->porCelular(TipoCuenta::Proveedor)->create();
    DB::table('sec_usuarios')->where('id', $cuenta->id)->update(['ultima_actividad_en' => now(), 'created_at' => now()->subYear()]);
    $proveedor = DB::table('prv_proveedores')->insertGetId([
        'usuario_titular_id' => $cuenta->id, 'tipo' => 'independiente', 'nombre' => 'Titular', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('prv_operadores')->insert(['proveedor_id' => $proveedor, 'usuario_id' => $cuenta->id, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);

    $this->artisan('indicadores:recalcular')->assertSuccessful();

    expect(DB::table('ind_posiciones')->where('usuario_id', $cuenta->id)->value('nivel'))->toBe('activo')
        ->and(app(IndicadoresDeCuentas::class)->deFicha($cuenta->id))->not->toBeNull();
});

test('una propiedad cargada el día del registro ya es haber hecho algo', function () {
    $cliente = clienteConActividad(60, 60);
    $indicadores = app(IndicadoresDeCuentas::class);

    expect($indicadores->deFicha($cliente->usuario_id)['nivel'])->toBe('sin_actividad');

    DB::table('sol_terrenos')->insert([
        'cliente_id' => $cliente->id, 'nombre' => 'La Esperanza', 'hectareas' => '10', 'created_at' => now()->subDays(60), 'updated_at' => now(),
    ]);

    expect($indicadores->deFicha($cliente->usuario_id)['nivel'])->toBe('poco_uso');
});

/** @param  list<string>  $permisos  el panel con un rol que solo tiene estos permisos. */
function panelConPermisos(object $prueba, array $permisos, array $menu = [], bool $conMemoria = false): void
{
    app()->instance(AutorizacionPanelWeb::class, new class($permisos, $menu) implements AutorizacionPanelWeb
    {
        /** @param  list<string>  $permisos */
        public function __construct(private readonly array $permisos, private readonly array $menu) {}

        public function tienePermiso(Request $request, string $codigo): bool
        {
            return in_array($codigo, $this->permisos, true);
        }

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function primerDestinoVisible(Request $request): string
        {
            return '/';
        }

        public function cascara(Request $request): array
        {
            return ['menu' => $this->menu, 'roles' => [], 'rolActivoId' => 1, 'activeRoleLabel' => 'Oficina', 'userName' => 'Oficina', 'tema' => 'light', 'notifications' => [], 'menuBadges' => [], 'version' => '1'];
        }
    });
    $oficina = SecUser::factory()->create();
    $prueba->withoutMiddleware([ResolverRolActivo::class, ExigirCambioDeContrasena::class, ...($conMemoria ? [] : [RecordarOrigenNavegacion::class])]);
    $prueba->actingAs($oficina, 'interno');
}

/** Un reclamo resuelto en contra del cliente. */
function reclamoEnContra(Cliente $cliente): void
{
    DB::statement('PRAGMA defer_foreign_keys = ON');
    $reclamo = DB::table('rcl_reclamos')->insertGetId([
        'solicitud_id' => 1, 'cliente_id' => $cliente->id, 'cliente_usuario_id' => $cliente->usuario_id, 'proveedor_id' => 1, 'abierta_por_rol' => 'proveedor',
        'abierta_por_usuario_id' => $cliente->usuario_id, 'motivo' => 'otro', 'detalle' => 'Prueba', 'monto_en_reclamo' => '1', 'estado' => 'resuelta', 'ronda' => 1,
        'movio_solicitud' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('rcl_resoluciones')->insert([
        'reclamo_id' => $reclamo, 'ronda' => 1, 'resultado' => 'a_favor_proveedor', 'monto_reembolso' => '0', 'comision_ajuste' => '0', 'derivada_a_seguro' => false,
        'mala_fe_cliente' => false, 'motivo' => 'Prueba', 'resuelta_por' => $cliente->usuario_id, 'resuelta_en' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('si no se puede escribir la actividad, la petición de la app sigue', function () {
    $cliente = clienteConActividad(40);
    $token = (new SecTokenDispositivo)->forceFill(['usuario_id' => $cliente->usuario_id]);
    $token->setRelation('tokenable', SecUsuarioApp::query()->findOrFail($cliente->usuario_id));
    DB::statement("CREATE TRIGGER falla BEFORE UPDATE OF ultima_actividad_en ON sec_usuarios BEGIN SELECT RAISE(ABORT, 'sin escritura'); END");

    (new ReflectionMethod(SeguridadServiceProvider::class, 'registrarActividad'))->invoke(null, $token);

    expect(DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->exists())->toBeTrue();
});

test('doce peticiones con la cuenta ya cargada escriben la actividad una sola vez', function () {
    $cliente = clienteConActividad(40);
    $registrar = new ReflectionMethod(SeguridadServiceProvider::class, 'registrarActividad');
    $tokens = array_map(function () use ($cliente) {
        $token = (new SecTokenDispositivo)->forceFill(['usuario_id' => $cliente->usuario_id]);

        return $token->setRelation('tokenable', SecUsuarioApp::query()->findOrFail($cliente->usuario_id));
    }, range(1, 12));
    DB::statement('CREATE TABLE escrituras (n integer)');
    DB::statement('CREATE TRIGGER cuenta AFTER UPDATE OF ultima_actividad_en ON sec_usuarios BEGIN INSERT INTO escrituras VALUES (1); END');

    foreach ($tokens as $token) {
        $registrar->invoke(null, $token);
    }

    expect(DB::table('escrituras')->count())->toBe(1);
});

test('la página de la cuenta no cuenta a un rol sin permiso lo que pasó en un reclamo', function () {
    $cliente = clienteConActividad(1);
    reclamoEnContra($cliente);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver']);

    expect(app(IndicadoresDeCuentas::class)->deFicha($cliente->usuario_id, fn () => true)['hechos'])->toHaveCount(1);
    $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertOk()
        ->assertSee('Hay 1 hecho que tu rol no puede ver')
        ->assertDontSee('Un reclamo se resolvió en su contra');
});

test('con el permiso de reclamos la página sí lo cuenta, con su enlace', function () {
    $cliente = clienteConActividad(1);
    reclamoEnContra($cliente);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver', 'reclamos.reclamo.ver']);

    $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertOk()
        ->assertSee('Un reclamo se resolvió en su contra')
        ->assertDontSee('que tu rol no puede ver');
});

test('una cuenta eliminada no tiene indicador, ni actividad, ni entra en el resumen', function () {
    $cliente = clienteConActividad(1);
    $indicadores = app(IndicadoresDeCuentas::class);
    $indicadores->refrescar($cliente->usuario_id);

    app(AnonimizarCuentaDeSeguridad::class)->ejecutar($cliente->usuario_id);
    DB::table('sec_eliminaciones')->insert(['usuario_id' => $cliente->usuario_id, 'tipo_cuenta' => 'cliente', 'estado' => 'ejecutada', 'solicitada_en' => now(), 'ejecutar_desde' => now(), 'created_at' => now(), 'updated_at' => now()]);
    foreach (app()->tagged('eliminacion.participantes') as $participante) {
        if (str_contains($participante::class, 'Indicadores')) {
            $participante->anonimizar($cliente->usuario_id);
        }
    }
    $this->artisan('indicadores:recalcular')->assertSuccessful();

    expect(DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->value('ultima_actividad_en'))->toBeNull()
        ->and(DB::table('ind_posiciones')->where('usuario_id', $cliente->usuario_id)->exists())->toBeFalse()
        ->and($indicadores->deFicha($cliente->usuario_id))->toBeNull()
        ->and(array_sum($indicadores->resumen()['cliente']))->toBe(0);
});

test('la lista muestra de mayor a menor riesgo las que requieren atención, y todas si se pide', function () {
    [$bloquear, $vetado, $atencion, $activo, $inactivo] = array_map(fn () => clienteConActividad(1), range(1, 5));
    foreach ([[$bloquear, -100, 'bloquear'], [$vetado, -100, 'vetado'], [$atencion, -30, 'atencion'], [$activo, 0, 'activo'], [$inactivo, 100, 'sin_actividad']] as [$c, $posicion, $nivel]) {
        DB::table('ind_posiciones')->insert(['usuario_id' => $c->usuario_id, 'tipo' => 'cliente', 'posicion' => $posicion, 'nivel' => $nivel, 'calculado_en' => now()]);
    }
    $indicadores = app(IndicadoresDeCuentas::class);
    $ids = fn (?string $nivel, bool $todas): array => array_map(fn (object $f): int => (int) $f->usuario_id, $indicadores->porRevisar(['cliente'], $nivel, $todas)->items());

    expect($ids(null, false))->toBe([$bloquear->usuario_id, $atencion->usuario_id])
        ->and($ids(null, true))->toBe([$vetado->usuario_id, $bloquear->usuario_id, $atencion->usuario_id, $activo->usuario_id, $inactivo->usuario_id])
        ->and($ids('sin_actividad', false))->toBe([$inactivo->usuario_id])
        ->and($indicadores->porAtender(['cliente']))->toBe(2)
        ->and($indicadores->porAtender(['operador']))->toBe(0);
});

test('la línea «qué pasó» de la lista no revela un hecho que el rol no puede ver', function () {
    $cliente = clienteConActividad(1);
    reclamoEnContra($cliente);
    app(IndicadoresDeCuentas::class)->refrescar($cliente->usuario_id);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver']);

    $this->get(route('panel.calificaciones.usuarios', ['ver' => 'todas']))->assertOk()
        ->assertSee($cliente->nombre)
        ->assertSee('Hay 1 hecho que tu rol no puede ver')
        ->assertDontSee('Reclamo resuelto en contra');
});

test('con el permiso de reclamos la lista sí dice qué pasó y la lista no calcula', function () {
    $cliente = clienteConActividad(1);
    reclamoEnContra($cliente);
    app(IndicadoresDeCuentas::class)->refrescar($cliente->usuario_id);
    foreach (range(1, 30) as $i) {
        clienteConActividad(1);
    }
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver', 'reclamos.reclamo.ver']);
    DB::enableQueryLog();

    $this->get(route('panel.calificaciones.usuarios', ['ver' => 'todas']))->assertOk()->assertSee('Reclamo resuelto en contra (3 puntos)');

    expect(count(DB::getQueryLog()))->toBeLessThan(40)
        ->and(DB::table('ind_posiciones')->count())->toBe(1);
});

test('quien solo ve penalizaciones ve solo esa pestaña y la dirección vieja llega', function () {
    panelConPermisos($this, ['calificaciones.sancion.ver']);

    $this->get('/panel/sanciones?q=7')->assertRedirect(route('panel.calificaciones.penalizaciones', ['q' => 7]));
    $this->get(route('panel.calificaciones.usuarios'))->assertRedirect(route('panel.calificaciones.penalizaciones'));
    $this->get(route('panel.calificaciones.penalizaciones'))->assertOk()
        ->assertDontSee('Usuarios por revisar')
        ->assertDontSee('href="'.route('panel.calificaciones.index').'"', false);
});

test('los permisos de cliente u operador no abren la sección por sí solos', function () {
    $cliente = clienteConActividad(1);
    panelConPermisos($this, ['solicitudes.cliente.ver', 'proveedores.operador.ver']);

    $this->get(route('panel.calificaciones.usuarios'))->assertForbidden();
    $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertForbidden();
    $this->get('/panel/sanciones')->assertForbidden();
});

test('suspender desde la cuenta usa el permiso de la ficha y solo si lo tiene', function () {
    $cliente = clienteConActividad(1);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver', 'solicitudes.cliente.suspender']);

    $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertOk()
        ->assertSee(route('panel.calificaciones.usuarios.suspender', $cliente->usuario_id), false)
        ->assertSee(route('panel.cuentas.clientes.show', $cliente), false);
});

test('en el menú sembrado hay una sola entrada y queda activa en cada pestaña', function () {
    $this->seed(CatalogoSeeder::class);
    $vivas = DB::table('sec_menus')->whereNull('deleted_at');
    expect((clone $vivas)->whereIn('ruta', ['panel.calificaciones.index', 'panel.calificaciones.usuarios', 'panel.calificaciones.penalizaciones', 'panel.sanciones.index'])->pluck('label')->all())
        ->toBe(['menu.solicitudes.items.calificaciones'])
        ->and((clone $vivas)->where('label', 'menu.solicitudes.items.sanciones')->exists())->toBeFalse();

    $cliente = clienteConActividad(1);
    $hijos = (clone $vivas)->where('label', 'like', 'menu.solicitudes.items.%')->get(['label', 'icono', 'ruta'])->map(fn (object $m): array => (array) $m)->all();
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver', 'calificaciones.calificacion.ver', 'calificaciones.sancion.ver'], [['label' => 'menu.solicitudes.label', 'icono' => 'star', 'hijos' => $hijos]]);

    foreach ([route('panel.calificaciones.usuarios'), route('panel.calificaciones.usuarios.show', $cliente->usuario_id), route('panel.calificaciones.index'), route('panel.calificaciones.penalizaciones')] as $url) {
        $html = (string) $this->get($url)->assertOk()->getContent();
        $lateral = Str::before(Str::after($html, 'id="ag-module-sidebar-nav"'), '</nav>');

        expect(substr_count($lateral, 'is-active'))->toBe(1);
    }
});

test('la migración del menú deja una sola entrada en una base ya sembrada y se puede deshacer', function () {
    $this->seed(CatalogoSeeder::class);
    $migracion = require database_path('migrations/2027_02_21_100300_une_penalizaciones_en_calificaciones.php');
    $ruta = fn (): ?string => DB::table('sec_menus')->where('label', 'menu.solicitudes.items.calificaciones')->value('ruta');

    $migracion->down();
    expect($ruta())->toBe('panel.calificaciones.index');
    $migracion->up();
    expect($ruta())->toBe('panel.calificaciones.usuarios');
});

test('el buscador de la lista encuentra por nombre en cualquier nivel', function () {
    [$uno, $otro] = [clienteConActividad(1), clienteConActividad(1)];
    app(IndicadoresDeCuentas::class)->refrescar($uno->usuario_id);
    app(IndicadoresDeCuentas::class)->refrescar($otro->usuario_id);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver']);

    $this->get(route('panel.calificaciones.usuarios', ['q' => $uno->nombre]))->assertOk()
        ->assertSee(route('panel.calificaciones.usuarios.show', $uno->usuario_id), false)
        ->assertDontSee(route('panel.calificaciones.usuarios.show', $otro->usuario_id).'?', false);
});

test('suspender desde la página de la cuenta guarda el motivo, lo registra y vuelve a ella', function () {
    $cliente = clienteConActividad(1);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver', 'solicitudes.cliente.suspender']);
    $pagina = route('panel.calificaciones.usuarios.show', $cliente->usuario_id);
    $antes = DB::table('plt_bitacoras')->where('tabla', 'sol_clientes')->where('registro_id', $cliente->id)->count();

    $this->from($pagina)->post(route('panel.cuentas.clientes.suspender', $cliente), ['motivo' => 'Rescinde seguido', 'desde' => 'listado'])
        ->assertRedirect($pagina)->assertSessionHasNoErrors();

    expect(DB::table('sol_clientes')->where('id', $cliente->id)->value('motivo_estado'))->toBe('Rescinde seguido')
        ->and(DB::table('sol_clientes')->where('id', $cliente->id)->value('estado'))->toBe('suspendido')
        ->and(DB::table('plt_bitacoras')->where('tabla', 'sol_clientes')->where('registro_id', $cliente->id)->count())->toBeGreaterThan($antes);
    $this->get($pagina)->assertOk()->assertDontSee('No se puede suspender')->assertDontSee('cuenta-suspender-modal')->assertSee('cuenta-reactivar-form', false);
});

test('una cuenta vetada lo dice en la lista y no ofrece suspender', function () {
    $cliente = clienteConActividad(1);
    DB::table('ind_posiciones')->insert(['usuario_id' => $cliente->usuario_id, 'tipo' => 'cliente', 'posicion' => -100, 'nivel' => 'vetado', 'calculado_en' => now(), 'vetado_en' => now()]);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver', 'solicitudes.cliente.suspender']);

    $this->get(route('panel.calificaciones.usuarios', ['ver' => 'cerradas']))->assertOk()->assertSee('Vetada por un administrador')->assertDontSee('Sin hechos en contra');
    $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertOk()->assertDontSee('cuenta-suspender-modal');
});

test('desde la ficha, Volver regresa a la página de la cuenta', function () {
    $cliente = clienteConActividad(1);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver'], conMemoria: true);
    $pagina = route('panel.calificaciones.usuarios.show', $cliente->usuario_id);

    $html = (string) $this->get($pagina)->assertOk()->getContent();
    preg_match('/href="([^"]*\/cuentas\/clientes\/'.$cliente->id.'\?[^"]*)"/', $html, $enlace);

    $this->get(html_entity_decode($enlace[1]))->assertOk()->assertSee('href="'.$pagina.'?_volver=', false);
});

test('una suspendida lleva su insignia y deja de estar pendiente', function () {
    $cliente = clienteConActividad(1);
    reclamoEnContra($cliente);
    $indicadores = app(IndicadoresDeCuentas::class);
    $indicadores->refrescar($cliente->usuario_id);
    expect($indicadores->porAtender(['cliente']))->toBe(1);

    $cliente->forceFill(['estado' => 'suspendido'])->save();
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver']);

    expect($indicadores->porAtender(['cliente']))->toBe(0);
    $this->get(route('panel.calificaciones.usuarios'))->assertOk()->assertDontSee($cliente->nombre);
    foreach (['todas', 'cerradas'] as $ver) {
        $this->get(route('panel.calificaciones.usuarios', ['ver' => $ver]))->assertOk()->assertSee($cliente->nombre)->assertSee('Suspendida');
    }
});

test('sin permiso de solicitudes el número de servicio va sin enlace', function () {
    $cliente = clienteConActividad(1);
    DB::statement('PRAGMA defer_foreign_keys = ON');
    DB::table('cal_penalizaciones')->insert(['solicitud_id' => 77, 'parte' => 'cliente', 'cliente_id' => $cliente->id, 'proveedor_id' => 1, 'autor_usuario_id' => $cliente->usuario_id, 'cuenta_usuario_id' => $cliente->usuario_id, 'tipo' => 'rescision', 'motivo' => 'Prueba', 'tramo' => 'iniciada', 'peso' => 1, 'puntos' => 3, 'causa' => 'propia', 'estado' => 'firme', 'origen' => 'rescision', 'created_at' => now(), 'updated_at' => now()]);
    panelConPermisos($this, ['calificaciones.sancion.ver', 'solicitudes.cliente.ver']);

    $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertOk()
        ->assertSee('Servicio #77')
        ->assertDontSee(route('panel.solicitudes.show', 77), false);
});

test('la lista filtra desde el panel de filtros del sistema y las KPI son tarjetas de cifra', function () {
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver']);

    $this->get(route('panel.calificaciones.usuarios', ['ver' => 'todas', 'orden' => 'recientes']))
        ->assertOk()
        ->assertSee('ag-filter-panel__trigger', false)
        ->assertSee('name="orden"', false)
        ->assertDontSee('ag-tabs--segmented', false)
        ->assertDontSee('ag-stat-card--nivel', false);
});

test('la cabecera de la cuenta muestra la foto de perfil solo a quien puede ver la cuenta', function () {
    $cliente = clienteConActividad(1);
    $ruta = '/api/personas/'.$cliente->usuario_id.'/foto';
    $pagina = route('panel.calificaciones.usuarios.show', $cliente->usuario_id);
    panelConPermisos($this, ['calificaciones.calificacion.ver', 'solicitudes.cliente.ver']);

    $this->get($pagina)->assertOk()->assertSee('ag-conducta__foto', false)->assertDontSee($ruta, false);

    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['foto_perfil_ref' => 'perfiles/foto.jpg']);
    $this->get($pagina)->assertOk()->assertSee($ruta.'?expires=', false)->assertSee('signature=', false);
});

test('sin permiso de ver la cuenta no hay página ni foto', function () {
    $cliente = clienteConActividad(1);
    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['foto_perfil_ref' => 'perfiles/foto.jpg']);
    panelConPermisos($this, ['calificaciones.calificacion.ver']);

    $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertForbidden();
});

test('desde Cuentas se llega a la calificación de la cuenta y «Volver» regresa al origen, sin mostrar el nivel', function (string $ruta, bool $esOperador) {
    $cliente = clienteConActividad(1);
    $usuario = $cliente->usuario_id;
    $id = $cliente->id;
    if ($esOperador) {
        $cuenta = SecUser::factory()->porCelular(TipoCuenta::Proveedor)->create();
        $usuario = $cuenta->id;
        $proveedor = DB::table('prv_proveedores')->insertGetId(['usuario_titular_id' => $usuario, 'tipo' => 'independiente', 'nombre' => 'Titular', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('prv_operadores')->insertGetId(['proveedor_id' => $proveedor, 'usuario_id' => $usuario, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    }
    panelConPermisos($this, ['solicitudes.cliente.ver', 'proveedores.operador.ver', 'calificaciones.calificacion.ver'], conMemoria: true);
    $destino = route('panel.calificaciones.usuarios.show', $usuario);

    foreach ([route($ruta.'.index'), route($ruta.'.show', $id)] as $origen) {
        $html = $this->get($origen)->assertOk()->assertSee('Ver calificación')->assertDontSee('ag-semaforo', false)->getContent();
        preg_match('#href="('.preg_quote($destino, '#').'\?[^"]*)"#', (string) $html, $enlace);

        $pagina = $this->get(html_entity_decode($enlace[1]))->assertOk()->getContent();
        preg_match('#href="([^"]*_volver=[^"]*)"#', (string) $pagina, $volver);

        expect(html_entity_decode($volver[1] ?? ''))->toStartWith($origen);
    }
})->with([
    'cliente' => ['panel.cuentas.clientes', false],
    'operador' => ['panel.cuentas.operadores', true],
]);

test('sin permiso de calificaciones o sin indicador, Cuentas no ofrece el enlace', function () {
    $cliente = clienteConActividad(1);
    $paginas = [route('panel.cuentas.clientes.index'), route('panel.cuentas.clientes.show', $cliente->id)];

    panelConPermisos($this, ['solicitudes.cliente.ver']);
    foreach ($paginas as $pagina) {
        $this->get($pagina)->assertOk()->assertDontSee('Ver calificación');
    }

    // Cuenta de revisión de las tiendas: su página daría 404.
    panelConPermisos($this, ['solicitudes.cliente.ver', 'calificaciones.calificacion.ver']);
    $correo = 'revision@example.com';
    DB::table('sec_usuarios')->where('id', $cliente->usuario_id)->update(['email' => $correo]);
    DB::table('sec_cuentas_revision')->insert(['correo' => $correo, 'app' => 'cliente', 'codigo' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    foreach ($paginas as $pagina) {
        $this->get($pagina)->assertOk()->assertDontSee('Ver calificación');
    }
});

test('el enlace no se ofrece para una cuenta sin usuario', function () {
    panelConPermisos($this, ['solicitudes.cliente.ver', 'calificaciones.calificacion.ver']);

    expect(app(EnlaceACalificacion::class)->para(Request::create('/panel'), 'cliente', [null], 'Clientes'))->toBe([]);
});

test('las cuatro tarjetas de la cuenta no comparten color en ningún nivel', function (int $reportes, int $dias, string $nivel) {
    $cliente = clienteConActividad($dias);
    DB::statement('PRAGMA defer_foreign_keys = ON');
    foreach ($reportes === 0 ? [] : range(1, $reportes) as $n) {
        $otro = clienteConActividad(1);
        DB::table('neg_reportes')->insert([
            'solicitud_id' => $n, 'reportante_usuario_id' => $otro->usuario_id, 'reportante_rol' => 'proveedor', 'reportado_usuario_id' => $cliente->usuario_id,
            'objeto' => 'conversacion', 'motivo' => 'otro', 'consentimiento_lectura' => true, 'estado' => 'resuelto', 'resolucion' => 'advertencia', 'resuelto_en' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    panelConPermisos($this, ['solicitudes.cliente.ver', 'calificaciones.calificacion.ver']);

    $html = (string) $this->get(route('panel.calificaciones.usuarios.show', $cliente->usuario_id))->assertOk()->getContent();
    preg_match_all('/class="ag-stat-card[^"]*"\s+data-state="([^"]+)"/', $html, $estados);

    expect($estados[1])->toBe([$nivel, 'distintivo-1', 'info', 'distintivo-2'])
        ->and(array_intersect(['distintivo-1', 'info', 'distintivo-2'], NivelesDelIndicador::TODOS))->toBe([]);
})->with([
    'activa' => [0, 1, 'activo'],
    'en atención' => [1, 1, 'atencion'],
    'en rojo' => [4, 1, 'bloquear'],
]);

test('los colores fijos de las tarjetas no coinciden con ningún color de nivel, en claro ni en oscuro', function (string $tema) {
    $base = (string) file_get_contents(resource_path('css/tokens/primitives/base.css'));
    $semantico = (string) file_get_contents(resource_path("css/tokens/semantic/{$tema}.css"));
    $resolver = function (string $token) use ($base, $semantico): string {
        preg_match('/--ag-color-'.$token.':\s*([^;]+);/', $semantico.$base, $valor);

        return preg_match('/^var\(--ag-color-([\w-]+)\)$/', trim($valor[1]), $alias) === 1
            ? (preg_match('/--ag-color-'.$alias[1].':\s*([^;]+);/', $base, $crudo) === 1 ? strtolower(trim($crudo[1])) : $alias[1])
            : strtolower(trim($valor[1]));
    };
    preg_match_all('/--ag-color-semaforo-[\w-]+:\s*(#[0-9a-fA-F]{6});/', $base, $niveles);
    $fijos = array_map($resolver, ['distintivo-1-contrast-fill', 'info-contrast-fill', 'distintivo-2-contrast-fill']);

    expect($niveles[1])->toHaveCount(9)
        ->and(array_unique($fijos))->toHaveCount(3)
        ->and(array_intersect($fijos, array_map('strtolower', $niveles[1])))->toBe([]);
})->with(['theme-light', 'theme-dark']);
