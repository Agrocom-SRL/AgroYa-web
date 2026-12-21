<?php

use App\Dominios\Flota\Aplicacion\AprobarDronesPendientesDeProveedor;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Cascada de aprobación de drones (ADR 0101, decisión del dueño del 2026-12-21): con una única cuenta
 * operador vigente, aprueba todos los drones pendientes del proveedor. Con más de una (enmienda del
 * 2026-12-21: un operador puede tener más de un dron), aprueba solo los que registró el operador que se
 * aprobó; sin saber cuál fue, no toca nada.
 */

uses(TestCase::class);

const ADP_PROVEEDOR = 1;
const ADP_OPERADOR_A = 601;
const ADP_OPERADOR_B = 602;

function adpMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_flo_dron_fotos_table',
        'create_flo_dron_cambios_estado_table',
    ]);

    $ahora = now();
    DB::table('prv_proveedores')->insert(['id' => ADP_PROVEEDOR, 'usuario_titular_id' => null, 'tipo' => 'tercero', 'razon_social' => 'Drones SRL', 'documento_fiscal' => '1111', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert(['id' => 11, 'proveedor_id' => ADP_PROVEEDOR, 'usuario_id' => ADP_OPERADOR_A, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert(['id' => 12, 'proveedor_id' => ADP_PROVEEDOR, 'usuario_id' => ADP_OPERADOR_B, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
}

function adpDron(int $id, int $registradoPor): void
{
    DB::table('flo_drones')->insert([
        'id' => $id, 'dueno_proveedor_id' => ADP_PROVEEDOR, 'operador_proveedor_id' => ADP_PROVEEDOR, 'marca' => 'DJI', 'modelo' => 'T40',
        'capacidad_tanque_l' => '40.00', 'estado' => 'pendiente', 'origen' => 'externo', 'created_by' => $registradoPor,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('flo_dron_fotos')->insert(['dron_id' => $id, 'archivo' => "drones/{$id}/foto.jpg", 'estado' => 'aprobada', 'created_at' => now(), 'updated_at' => now()]);
}

beforeEach(fn () => adpMundo());

test('con más de un operador, aprobar a uno aprueba solo los drones que él registró', function () {
    adpDron(1, ADP_OPERADOR_A);
    adpDron(2, ADP_OPERADOR_B);

    app(AprobarDronesPendientesDeProveedor::class)->aprobarPendientesDe(ADP_PROVEEDOR, 999, 'aprobado con el operador', 11);

    expect(DB::table('flo_drones')->where('id', 1)->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_drones')->where('id', 2)->value('estado'))->toBe('pendiente')
        ->and((int) DB::table('flo_equipos')->where('dron_id', 1)->value('operador_id'))->toBe(11)
        ->and(DB::table('flo_equipos')->where('dron_id', 2)->exists())->toBeFalse();
});

test('con más de un operador y sin saber a cuál se aprobó, no toca ningún dron', function () {
    adpDron(1, ADP_OPERADOR_A);

    app(AprobarDronesPendientesDeProveedor::class)->aprobarPendientesDe(ADP_PROVEEDOR, 999, 'aprobado con el proveedor');

    expect(DB::table('flo_drones')->where('id', 1)->value('estado'))->toBe('pendiente');
});

test('con una única cuenta operador vigente, aprueba todos los drones pendientes del proveedor', function () {
    DB::table('prv_operadores')->where('id', 12)->delete();
    adpDron(1, ADP_OPERADOR_A);
    adpDron(2, 777); // registrado por alguien que ya no es operador de este proveedor: igual se aprueba, no hay ambigüedad.

    app(AprobarDronesPendientesDeProveedor::class)->aprobarPendientesDe(ADP_PROVEEDOR, 999, 'aprobado con el operador', 11);

    expect(DB::table('flo_drones')->where('id', 1)->value('estado'))->toBe('aprobado')
        ->and(DB::table('flo_drones')->where('id', 2)->value('estado'))->toBe('aprobado');
});
