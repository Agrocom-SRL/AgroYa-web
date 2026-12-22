<?php

use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Decisión del dueño (2026-12-22): «solo hay cuentas cliente u operador». Cierra el caso que las dos
 * migraciones anteriores (independiente; tercero/propio con titular-operador) dejaban sin resolver: un titular
 * de cualquier `tipo` que todavía no tenía su propia fila de operador. Esta migración (1) le crea una, y (2)
 * mueve lo que seguía en `ver_documentos` con `sujeto_tipo='proveedor'` hacia esa fila.
 */

uses(TestCase::class);

const GOT_TITULAR_SIN_OPERADOR = 901;
const GOT_PROVEEDOR_TERCERO_ID = 31;
const GOT_TITULAR_YA_OPERADOR_DE_OTRO = 902;
const GOT_PROVEEDOR_PROPIO_ID = 32;
const GOT_OPERADOR_DE_OTRO_ID = 33;

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
        // Crea `respaldo_ver_documentos_sujeto`, que la migración bajo prueba reutiliza.
        'migra_documentos_de_proveedor_independiente_a_operador',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }
});

function gotCorrerMigracionNueva(): void
{
    (require database_path('migrations/2027_02_10_100000_crea_operador_del_titular_y_migra_documentos_restantes.php'))->up();
}

test('a un tercero cuyo titular todavía no es operador, esta migración le crea su propia fila de operador', function () {
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => GOT_PROVEEDOR_TERCERO_ID, 'usuario_titular_id' => GOT_TITULAR_SIN_OPERADOR, 'tipo' => 'tercero', 'razon_social' => 'Fumiganes SRL',
        'documento_fiscal' => '7654321', 'telefono' => '+59170011223', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('ver_documentos')->insert([
        'sujeto_tipo' => 'proveedor', 'sujeto_id' => GOT_PROVEEDOR_TERCERO_ID, 'tipo' => 'selfie', 'pagina' => 1, 'estado' => 'aprobado',
        'archivo_ref' => 'proveedores/31/documentos/a.jpg', 'nombre_original' => 'a.jpg', 'mime' => 'image/jpeg', 'bytes' => 10, 'subido_por' => GOT_TITULAR_SIN_OPERADOR,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    gotCorrerMigracionNueva();

    $operador = DB::table('prv_operadores')->where('proveedor_id', GOT_PROVEEDOR_TERCERO_ID)->where('usuario_id', GOT_TITULAR_SIN_OPERADOR)->first();
    expect($operador)->not->toBeNull();
    expect($operador->estado)->toBe('pendiente');

    // El documento que seguía como `proveedor` queda bajo la fila de operador recién creada, nunca bajo `proveedor`.
    expect(DB::table('ver_documentos')->where('sujeto_tipo', 'proveedor')->count())->toBe(0);
    $documento = DB::table('ver_documentos')->where('sujeto_tipo', 'operador')->where('sujeto_id', $operador->id)->first();
    expect($documento)->not->toBeNull();
});

test('un titular que ya es operador de otro proveedor no recibe una segunda fila', function () {
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => GOT_PROVEEDOR_PROPIO_ID, 'usuario_titular_id' => GOT_TITULAR_YA_OPERADOR_DE_OTRO, 'tipo' => 'propio', 'razon_social' => 'Agrocom SRL',
        'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => GOT_OPERADOR_DE_OTRO_ID, 'proveedor_id' => GOT_PROVEEDOR_PROPIO_ID + 100, 'usuario_id' => GOT_TITULAR_YA_OPERADOR_DE_OTRO,
        'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    gotCorrerMigracionNueva();

    expect(DB::table('prv_operadores')->where('usuario_id', GOT_TITULAR_YA_OPERADOR_DE_OTRO)->count())->toBe(1);
});

test('down() retira el operador que esta migración creó y deja los documentos como estaban', function () {
    $ahora = now();
    DB::table('prv_proveedores')->insert([
        'id' => GOT_PROVEEDOR_TERCERO_ID, 'usuario_titular_id' => GOT_TITULAR_SIN_OPERADOR, 'tipo' => 'tercero', 'razon_social' => 'Fumiganes SRL',
        'documento_fiscal' => '7654321', 'telefono' => '+59170011223', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('ver_documentos')->insert([
        'sujeto_tipo' => 'proveedor', 'sujeto_id' => GOT_PROVEEDOR_TERCERO_ID, 'tipo' => 'selfie', 'pagina' => 1, 'estado' => 'aprobado',
        'archivo_ref' => 'proveedores/31/documentos/a.jpg', 'nombre_original' => 'a.jpg', 'mime' => 'image/jpeg', 'bytes' => 10, 'subido_por' => GOT_TITULAR_SIN_OPERADOR,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    $migracion = require database_path('migrations/2027_02_10_100000_crea_operador_del_titular_y_migra_documentos_restantes.php');
    $migracion->up();
    $migracion->down();

    expect(DB::table('prv_operadores')->where('proveedor_id', GOT_PROVEEDOR_TERCERO_ID)->count())->toBe(0);
    $documento = DB::table('ver_documentos')->first();
    expect($documento->sujeto_tipo)->toBe('proveedor');
    expect($documento->sujeto_id)->toBe(GOT_PROVEEDOR_TERCERO_ID);
});
