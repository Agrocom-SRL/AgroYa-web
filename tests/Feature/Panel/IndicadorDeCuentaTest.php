<?php

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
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
        'usuario_id' => $cuenta->id, 'tipo' => 'persona', 'razon_social' => "Cliente {$cuenta->id}", 'estado' => 'aprobado',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return Cliente::query()->findOrFail($id);
}

test('el listado se filtra por nivel y se ordena por posición', function () {
    $activo = clienteConActividad(1);
    $poco = clienteConActividad(60);
    $inactivo = clienteConActividad(380);
    $indicadores = app(IndicadoresDeCuentas::class);
    $this->artisan('indicadores:recalcular', ['--faltantes' => true])->assertSuccessful();

    $filtrado = Cliente::query();
    $indicadores->aplicar($filtrado, 'cliente', 'usuario_id', 'poco_uso', null);
    $ordenado = Cliente::query();
    $indicadores->aplicar($ordenado, 'cliente', 'usuario_id', null, 'inactividad');

    expect($filtrado->pluck('id')->all())->toBe([$poco->id])
        ->and($ordenado->pluck('id')->all())->toBe([$inactivo->id, $poco->id, $activo->id])
        ->and($indicadores->resumen()['cliente'])->toMatchArray(['activo' => 1, 'poco_uso' => 1, 'sin_actividad' => 1]);
});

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
        'usuario_titular_id' => $cuenta->id, 'tipo' => 'independiente', 'razon_social' => 'Titular', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('prv_operadores')->insert(['proveedor_id' => $proveedor, 'usuario_id' => $cuenta->id, 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);

    $this->artisan('indicadores:recalcular')->assertSuccessful();

    expect(app(IndicadoresDeCuentas::class)->deListado([$cuenta->id]))->toBe([$cuenta->id => ['posicion' => 0, 'nivel' => 'activo']])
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
function panelConPermisos(object $prueba, array $permisos): void
{
    app()->instance(AutorizacionPanelWeb::class, new class($permisos) implements AutorizacionPanelWeb
    {
        /** @param  list<string>  $permisos */
        public function __construct(private readonly array $permisos) {}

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
            return ['menu' => [], 'roles' => [], 'rolActivoId' => 1, 'activeRoleLabel' => 'Oficina', 'userName' => 'Oficina', 'tema' => 'light', 'notifications' => [], 'menuBadges' => [], 'version' => '1'];
        }
    });
    $oficina = SecUser::factory()->create();
    $prueba->withoutMiddleware([ResolverRolActivo::class, ExigirCambioDeContrasena::class, RecordarOrigenNavegacion::class]);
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

test('la ficha no cuenta a un rol sin permiso lo que pasó en un reclamo', function () {
    $cliente = clienteConActividad(1);
    reclamoEnContra($cliente);
    panelConPermisos($this, ['solicitudes.cliente.ver']);

    expect(app(IndicadoresDeCuentas::class)->deFicha($cliente->usuario_id, fn () => true)['hechos'])->toHaveCount(1);
    $this->get(route('panel.cuentas.clientes.show', $cliente))->assertOk()
        ->assertSee('Hay 1 hecho que tu rol no puede ver')
        ->assertDontSee('Un reclamo se resolvió en su contra');
});

test('con el permiso de reclamos la ficha sí lo cuenta, con su enlace', function () {
    $cliente = clienteConActividad(1);
    reclamoEnContra($cliente);
    panelConPermisos($this, ['solicitudes.cliente.ver', 'reclamos.reclamo.ver']);

    $this->get(route('panel.cuentas.clientes.show', $cliente))->assertOk()
        ->assertSee('Un reclamo se resolvió en su contra')
        ->assertDontSee('que tu rol no puede ver');
});

test('las cuentas sin calcular van al final y el vetado antes que se recomienda bloquear', function () {
    [$sinCalcular, $bloquear, $vetado, $activo] = [clienteConActividad(1), clienteConActividad(1), clienteConActividad(1), clienteConActividad(1)];
    foreach ([[$bloquear, -100, 'bloquear'], [$vetado, -100, 'vetado'], [$activo, 0, 'activo']] as [$c, $posicion, $nivel]) {
        DB::table('ind_posiciones')->insert(['usuario_id' => $c->usuario_id, 'tipo' => 'cliente', 'posicion' => $posicion, 'nivel' => $nivel, 'calculado_en' => now()]);
    }
    $orden = function (string $orden): array {
        $consulta = Cliente::query();
        app(IndicadoresDeCuentas::class)->aplicar($consulta, 'cliente', 'usuario_id', null, $orden);

        return $consulta->orderByDesc('id')->pluck('id')->all();
    };

    expect($orden('riesgo'))->toBe([$vetado->id, $bloquear->id, $activo->id, $sinCalcular->id])
        ->and($orden('inactividad'))->toBe([$activo->id, $vetado->id, $bloquear->id, $sinCalcular->id]);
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
        ->and($indicadores->deListado([$cliente->usuario_id])[$cliente->usuario_id]['nivel'])->toBe('excluida')
        ->and(array_sum($indicadores->resumen()['cliente']))->toBe(0);
});

test('el listado no calcula en masa: lo que falta lo toma la tarea', function () {
    foreach (range(1, 30) as $i) {
        clienteConActividad(1);
    }
    panelConPermisos($this, ['solicitudes.cliente.ver']);
    DB::enableQueryLog();

    $this->get(route('panel.cuentas.clientes.index', ['orden' => 'riesgo']))->assertOk()->assertSee('Sin calcular');

    expect(count(DB::getQueryLog()))->toBeLessThan(40)
        ->and(DB::table('ind_posiciones')->count())->toBe(0);

    $this->artisan('indicadores:recalcular', ['--faltantes' => true])->assertSuccessful();

    expect(DB::table('ind_posiciones')->count())->toBe(30);
});

test('buscar conserva nivel, orden y estado', function () {
    panelConPermisos($this, ['solicitudes.cliente.ver', 'proveedores.operador.ver']);
    $filtros = ['nivel' => 'activo', 'orden' => 'riesgo', 'estado' => 'aprobado'];

    foreach (['panel.cuentas.clientes.index', 'panel.cuentas.operadores.index'] as $ruta) {
        $html = (string) $this->get(route($ruta, $filtros))->assertOk()->getContent();
        $buscador = Str::before(Str::after($html, 'class="ag-table-search-wrap"'), '</form>');

        foreach ($filtros as $campo => $valor) {
            expect($buscador)->toContain("name=\"{$campo}\" value=\"{$valor}\"");
        }
    }
});

test('el punto del listado separa riesgo de uso también por la forma y la leve tira a amarillo', function () {
    expect((string) $this->blade('<x-atoms.semaforo-punto nivel="leve" />'))->toContain('ag-semaforo-punto__color--riesgo')
        ->and((string) $this->blade('<x-atoms.semaforo-punto nivel="poco_uso" />'))->not->toContain('--riesgo')
        ->and((string) file_get_contents(resource_path('css/tokens/primitives/base.css')))->toContain('--ag-color-semaforo-oliva: #e3c81f;');
});
