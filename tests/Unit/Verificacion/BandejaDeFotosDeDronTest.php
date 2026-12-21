<?php

use App\Dominios\Flota\Contratos\BandejaDeFotosDeDron;
use App\Dominios\Flota\Contratos\FotoDeDronNoRevisada;
use App\Dominios\Flota\Contratos\FotoEnBandeja;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\TestCase;

/*
 * Bandeja «Fotos de drones» de Verificación (ADR 0096, F2b): las fotos de todos los drones con su dueño, las que esperan
 * revisión primero y la más vieja antes, con filtro por estado y búsqueda por marca o modelo; las borradas y las de un dron
 * borrado no aparecen. Revisar pasa por la misma regla que la ficha del dron: el rechazo lleva motivo.
 */

uses(TestCase::class);

function bfdMundo(): void
{
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_prv_proveedores_table', 'create_flo_drones_table', 'create_flo_dron_fotos_table']);

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos([
        7 => new DatosProveedor(7, 70, 'independiente', 'Fumigaciones Siete', 'aprobado'),
        8 => new DatosProveedor(8, 80, 'tercero', 'Drones Ocho', 'aprobado'),
    ]));

    foreach ([[1, 7, 'DJI', 'Agras T40'], [2, 8, 'XAG', 'P100'], [3, 8, 'DJI', 'Agras T10']] as [$id, $dueno, $marca, $modelo]) {
        DB::table('flo_drones')->insert([
            'id' => $id, 'dueno_proveedor_id' => $dueno, 'operador_proveedor_id' => $dueno, 'marca' => $marca, 'modelo' => $modelo,
            'capacidad_tanque_l' => '40.00', 'estado' => 'pendiente', 'origen' => 'app', 'created_at' => now(), 'updated_at' => now(),
            'deleted_at' => $id === 3 ? now() : null,
        ]);
    }
}

function bfdFoto(int $dron, string $estado, string $creada, bool $borrada = false): int
{
    return DB::table('flo_dron_fotos')->insertGetId([
        'dron_id' => $dron, 'archivo' => "drones/{$dron}/fotos/".uniqid().'.jpg', 'estado' => $estado,
        'motivo' => $estado === 'rechazada' ? 'Borrosa' : null, 'created_at' => $creada, 'updated_at' => $creada,
        'deleted_at' => $borrada ? now() : null,
    ]);
}

/** @return list<int> */
function bfdIds(?string $estado = null, ?string $busqueda = null): array
{
    return array_map(fn (FotoEnBandeja $f): int => $f->id, app(BandejaDeFotosDeDron::class)->listar($estado, $busqueda)->items());
}

beforeEach(fn () => bfdMundo());

test('las fotos en revisión van primero, la más vieja antes, y las borradas o de un dron borrado no aparecen', function () {
    $aprobada = bfdFoto(1, 'aprobada', '2026-12-01 10:00:00');
    $nueva = bfdFoto(2, 'en_revision', '2026-12-10 10:00:00');
    $vieja = bfdFoto(1, 'en_revision', '2026-12-05 10:00:00');
    $rechazada = bfdFoto(2, 'rechazada', '2026-12-02 10:00:00');
    bfdFoto(1, 'en_revision', '2026-12-03 10:00:00', borrada: true);
    bfdFoto(3, 'en_revision', '2026-12-03 10:00:00');

    expect(bfdIds())->toBe([$vieja, $nueva, $rechazada, $aprobada]);
});

test('cada foto trae su dron y el nombre de su dueño', function () {
    $id = bfdFoto(2, 'rechazada', '2026-12-02 10:00:00');
    $foto = app(BandejaDeFotosDeDron::class)->listar(null, null)->items()[0];

    expect($foto->id)->toBe($id)
        ->and($foto->dronId)->toBe(2)
        ->and($foto->dron)->toBe('XAG P100')
        ->and($foto->proveedor)->toBe('Drones Ocho')
        ->and($foto->motivo)->toBe('Borrosa');
});

test('filtra por estado, ignora un estado desconocido y busca por marca o modelo', function () {
    $t40 = bfdFoto(1, 'en_revision', '2026-12-05 10:00:00');
    $p100 = bfdFoto(2, 'aprobada', '2026-12-06 10:00:00');

    expect(bfdIds('aprobada'))->toBe([$p100])
        ->and(bfdIds('inventado'))->toBe([$t40, $p100])
        ->and(bfdIds(null, 'agras'))->toBe([$t40])
        ->and(bfdIds(null, 'XAG'))->toBe([$p100]);
});

test('aprobar cambia el estado; rechazar sin motivo no se puede y no cambia nada', function () {
    $id = bfdFoto(1, 'en_revision', '2026-12-05 10:00:00');
    $bandeja = app(BandejaDeFotosDeDron::class);

    expect(fn () => $bandeja->revisar(1, $id, false, '  '))->toThrow(FotoDeDronNoRevisada::class)
        ->and(DB::table('flo_dron_fotos')->where('id', $id)->value('estado'))->toBe('en_revision');

    $bandeja->revisar(1, $id, true, null);

    expect(DB::table('flo_dron_fotos')->where('id', $id)->value('estado'))->toBe('aprobada');
});
