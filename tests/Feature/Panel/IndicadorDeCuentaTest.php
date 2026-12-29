<?php

use App\Dominios\Indicadores\Contratos\IndicadoresDeCuentas;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUsuarioApp;
use App\Dominios\Seguridad\Infraestructura\SeguridadServiceProvider;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/* El indicador de color sobre el esquema real (ADR 0111): hechos confirmados, guardado, filtro y orden. */

uses(RefreshDatabase::class);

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
