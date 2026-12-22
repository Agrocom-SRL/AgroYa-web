<?php

use App\Dominios\Flota\Contratos\LecturaEquipos;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0062, enmienda 2026-12-21: la verificación por la oficina habilita al operador para operar, igual que al
 * cliente. Un operador aprobado por la oficina (`prv_operadores.verificada_por_oficina_en`) cuenta como
 * documentado para la aptitud de su equipo ({@see \App\Dominios\Flota\Infraestructura\LecturaEquiposEloquent})
 * aunque le falten documentos de verdad; la app le sigue pidiendo completarlos (eso no cambia acá).
 */

uses(TestCase::class);

const AVO_TITULAR = 901;
const AVO_OPERADOR = 902;

function avoMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'create_prv_auxiliares_table',
        'create_flo_drones_table',
        'create_flo_equipos_table',
        'create_flo_dron_fotos_table',
        'create_flo_dron_cambios_estado_table',
        'create_prv_documentos_table',
        'renombra_prv_documentos_a_ver_documentos',
    ]);

    $ahora = now();

    DB::table('prv_proveedores')->insert([
        'id' => 1, 'usuario_titular_id' => AVO_TITULAR, 'tipo' => 'tercero', 'razon_social' => 'Drones del Oriente',
        'documento_fiscal' => '2222', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    $dronId = DB::table('flo_drones')->insertGetId([
        'dueno_proveedor_id' => 1, 'operador_proveedor_id' => 1, 'marca' => 'DJI', 'modelo' => 'T40',
        'capacidad_tanque_l' => '40.00', 'estado' => 'aprobado', 'origen' => 'externo', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    DB::table('flo_equipos')->insert([
        'proveedor_id' => 1, 'operador_id' => 21, 'dron_id' => $dronId, 'vigente_desde' => now()->subDay()->toDateString(),
        'vigente_hasta' => null, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

test('un operador verificado por la oficina con dron aprobado es apto aunque le falten documentos', function () {
    avoMundo();

    DB::table('prv_operadores')->insert([
        'id' => 21, 'proveedor_id' => 1, 'usuario_id' => AVO_OPERADOR, 'estado' => 'aprobado',
        'verificada_por_oficina_en' => now(), 'verificada_por_oficina_por' => 1, 'verificada_por_oficina_motivo' => 'Comprobado en la oficina',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $aptos = app(LecturaEquipos::class)->aptosDe(1);

    expect($aptos)->toHaveCount(1)
        ->and($aptos[0]->operadorId)->toBe(21);
});

test('sin la marca de la oficina y sin documentos, el operador no es apto', function () {
    avoMundo();

    DB::table('prv_operadores')->insert([
        'id' => 21, 'proveedor_id' => 1, 'usuario_id' => AVO_OPERADOR, 'estado' => 'aprobado',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(app(LecturaEquipos::class)->aptosDe(1))->toBe([]);
});
