<?php

use App\Dominios\Solicitudes\Aplicacion\EliminacionDeCliente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Lo que Solicitudes aporta a la eliminación de una cuenta de cliente (ADR 0047, puntos 3 y 6): un servicio adjudicado o en
 * ejecución la impide; al ejecutarla se borran la empresa, los contactos, los terrenos sin servicio y las fotos, y en los
 * servicios registrados se borran el contorno de los lotes, los accesos, las observaciones, el municipio y la comunidad.
 */

uses(TestCase::class);

const EC_USUARIO = 501;

function ecMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_prv_proveedores_table',
        'create_sol_solicitudes_servicio_table',
        'create_sol_terreno_fotos_table',
        'crea_sec_contactos_referencia',
        'create_flo_drones_table',
        'create_prv_documentos_table',
        'agrega_verificacion_de_cliente', 'renombra_prv_documentos_a_ver_documentos',
    ]);

    foreach (['ver_documentos', 'sol_solicitudes_servicio', 'sol_terreno_fotos', 'sol_terrenos', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('sol_clientes')->insert(['id' => 1, 'usuario_id' => EC_USUARIO, 'tipo' => 'empresa', 'razon_social' => 'Agro Antelo SRL', 'documento_fiscal' => '1020304050', 'telefono' => '+59170012345', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);

    foreach ([[1, 'Lote norte'], [2, 'Lote sur']] as [$id, $nombre]) {
        DB::table('sol_terrenos')->insert([
            'id' => $id, 'cliente_id' => 1, 'nombre' => $nombre, 'geometria' => json_encode(['type' => 'Polygon']), 'latitud' => '-17.5000000', 'longitud' => '-63.5000000', 'hectareas' => '10.0000',
            'referencias_acceso' => 'Por el camino del molino', 'colindantes_sensibles' => 'Apiario', 'municipio' => 'Cotoca', 'comunidad' => 'San José',
            'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
    }

    Storage::fake('local');
    Storage::disk('local')->put('terrenos/1/foto.jpg', 'x');
    DB::table('sol_terreno_fotos')->insert(['terreno_id' => 1, 'archivo' => 'terrenos/1/foto.jpg', 'hash' => str_repeat('a', 64), 'bytes' => 1, 'created_at' => $ahora, 'updated_at' => $ahora]);
}

function ecSolicitud(int $id, int $terreno, string $estado): void
{
    DB::table('sol_solicitudes_servicio')->insert([
        'id' => $id, 'uuid_cliente' => "00000000-0000-4000-8000-00000000000{$id}", 'cliente_id' => 1, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'fumigacion',
        'hectareas_solicitadas' => '10.0000', 'producto_indicado' => 'Glifosato', 'ventana_desde' => '2026-12-01', 'ventana_hasta' => '2026-12-10',
        'observaciones' => 'Llamar antes de llegar', 'estado' => $estado, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('un servicio adjudicado o en ejecución impide eliminar; uno finalizado o abierto no', function (string $estado, array $esperado) {
    ecMundo();
    ecSolicitud(1, 1, $estado);

    expect(app(EliminacionDeCliente::class)->impedimentos(EC_USUARIO))->toBe($esperado);
})->with([
    'adjudicada' => ['adjudicada', ['servicio_en_curso']],
    'en ejecución' => ['en_ejecucion', ['servicio_en_curso']],
    'finalizada' => ['finalizada', []],
    'abierta' => ['abierta', []],
    'cancelada' => ['cancelada', []],
]);

it('otra cuenta no tiene impedimentos por los servicios del cliente', function () {
    ecMundo();
    ecSolicitud(1, 1, 'en_ejecucion');

    expect(app(EliminacionDeCliente::class)->impedimentos(999))->toBe([]);
});

it('al ejecutar borra la empresa, los contactos, los terrenos sin servicio y las fotos, y limpia los servicios que se conservan', function () {
    ecMundo();
    ecSolicitud(1, 1, 'finalizada');

    app(EliminacionDeCliente::class)->anonimizar(EC_USUARIO);

    $cliente = DB::table('sol_clientes')->first();
    expect($cliente->razon_social)->toBe('Cuenta eliminada')->and($cliente->documento_fiscal)->toBeNull()->and($cliente->telefono)->toBeNull();
    expect(DB::table('sol_terreno_fotos')->count())->toBe(0);
    Storage::disk('local')->assertMissing('terrenos/1/foto.jpg');

    // El terreno 2 no tenía servicio: se borra. El 1 sí: se conserva sin contorno, accesos, municipio ni comunidad.
    expect(DB::table('sol_terrenos')->pluck('id')->all())->toBe([1]);
    $terreno = DB::table('sol_terrenos')->first();
    expect($terreno->geometria)->toBeNull()->and($terreno->latitud)->toBeNull()->and($terreno->longitud)->toBeNull()->and($terreno->referencias_acceso)->toBeNull()->and($terreno->colindantes_sensibles)->toBeNull()
        ->and($terreno->municipio)->toBeNull()->and($terreno->comunidad)->toBeNull()->and($terreno->nombre)->toBe('Terreno eliminado');

    // El servicio se conserva como registro del resultado, sin sus observaciones ni el contacto.
    $servicio = DB::table('sol_solicitudes_servicio')->first();
    expect($servicio->estado)->toBe('finalizada')->and($servicio->hectareas_solicitadas)->toEqual('10.0000')
        ->and($servicio->observaciones)->toBeNull();
});

it('anonimizar dos veces deja lo mismo', function () {
    ecMundo();
    ecSolicitud(1, 1, 'finalizada');

    $caso = app(EliminacionDeCliente::class);
    $caso->anonimizar(EC_USUARIO);
    $primera = [DB::table('sol_clientes')->get()->all(), DB::table('sol_terrenos')->get()->all()];
    $caso->anonimizar(EC_USUARIO);

    expect([DB::table('sol_clientes')->get()->all(), DB::table('sol_terrenos')->get()->all()])->toEqual($primera);
});

it('redacta en la bitácora el detalle de las hectáreas aunque lo haya escrito otra persona', function () {
    ecMundo();
    ecSolicitud(1, 1, 'finalizada');
    DB::table('plt_bitacoras')->delete();
    DB::table('plt_bitacoras')->insert([
        'usuario_id' => EC_USUARIO + 1, 'tabla' => 'sol_solicitudes_servicio', 'registro_id' => 1, 'accion' => 'actualizado',
        'antes' => json_encode(['detalle_hectareas' => 'Entrada por lo de Rosa']), 'despues' => json_encode(['detalle_hectareas' => 'Preguntar por Beto', 'estado' => 'finalizada']),
    ]);

    app(EliminacionDeCliente::class)->anonimizar(EC_USUARIO);

    $fila = DB::table('plt_bitacoras')->first();

    expect(json_decode($fila->antes, true))->toBe(['detalle_hectareas' => '[eliminado]'])
        ->and(json_decode($fila->despues, true))->toBe(['detalle_hectareas' => '[eliminado]', 'estado' => 'finalizada']);
});

it('conserva en la bitácora los motivos que escribió la otra parte y borra los datos del cliente', function () {
    ecMundo();
    ecSolicitud(1, 1, 'finalizada');
    DB::table('plt_bitacoras')->delete();
    $motivos = ['motivo_cancelacion' => 'No llegó nadie al lote', 'motivo_rescision' => 'El cliente cambió la fecha', 'motivo' => 'Reclamo abierto'];
    DB::table('plt_bitacoras')->insert([
        'usuario_id' => EC_USUARIO + 1, 'tabla' => 'sol_solicitudes_servicio', 'registro_id' => 1, 'accion' => 'actualizado',
        'despues' => json_encode([...$motivos, 'observaciones' => 'Llamar a Rosa', 'justificacion_precio' => 'Vivo lejos']),
    ]);

    app(EliminacionDeCliente::class)->anonimizar(EC_USUARIO);

    expect(json_decode(DB::table('plt_bitacoras')->value('despues'), true))
        ->toBe([...$motivos, 'observaciones' => '[eliminado]', 'justificacion_precio' => '[eliminado]']);
});
