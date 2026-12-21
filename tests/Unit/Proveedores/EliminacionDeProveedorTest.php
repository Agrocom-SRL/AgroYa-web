<?php

use App\Dominios\Proveedores\Aplicacion\EliminacionDeProveedor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Lo que Proveedores aporta a la eliminación de una cuenta de proveedor (ADR 0047, puntos 3 y 6): los operadores vinculados
 * activos la impiden; al ejecutarla se borran los documentos con sus archivos y los datos personales de la ficha.
 */

uses(TestCase::class);

const EP_TITULAR = 601;
const EP_OPERADOR = 602;

function epMundo(string $estadoDelOtroOperador = 'aprobado'): void
{
    Esquema::migrar(['create_plt_bitacoras_table', 'create_prv_proveedores_table', 'create_prv_operadores_table', 'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos']);

    foreach (['ver_documentos', 'prv_operadores', 'prv_proveedores'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => EP_TITULAR, 'tipo' => 'tercero', 'razon_social' => 'Mamani Agroservicios', 'documento_fiscal' => '4521897012', 'telefono' => '+59170012345', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert([
        ['id' => 11, 'proveedor_id' => 1, 'usuario_id' => EP_TITULAR, 'licencia_numero' => 'RPA-1', 'licencia_vence' => '2027-12-31', 'categoria_habilitacion' => 'RPAS', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora],
        ['id' => 12, 'proveedor_id' => 1, 'usuario_id' => EP_OPERADOR, 'licencia_numero' => 'RPA-2', 'licencia_vence' => '2027-12-31', 'categoria_habilitacion' => 'RPAS', 'estado' => $estadoDelOtroOperador, 'created_at' => $ahora, 'updated_at' => $ahora],
    ]);

    Storage::fake('local');
    Storage::disk('local')->put('proveedores/1/documentos/licencia.pdf', 'x');
    DB::table('ver_documentos')->insert(['sujeto_tipo' => 'proveedor', 'sujeto_id' => 1, 'tipo' => 'selfie', 'archivo_ref' => 'proveedores/1/documentos/licencia.pdf', 'mime' => 'application/pdf', 'bytes' => 1, 'estado' => 'aprobado', 'subido_por' => EP_TITULAR, 'created_at' => $ahora, 'updated_at' => $ahora]);
}

it('un operador vinculado activo impide que el titular elimine su cuenta', function () {
    epMundo();

    expect(app(EliminacionDeProveedor::class)->impedimentos(EP_TITULAR))->toBe(['operadores_vinculados']);
});

it('un operador no aprobado o el propio titular no lo impiden, ni al operador', function () {
    epMundo('pendiente');
    expect(app(EliminacionDeProveedor::class)->impedimentos(EP_TITULAR))->toBe([]);

    epMundo();
    expect(app(EliminacionDeProveedor::class)->impedimentos(EP_OPERADOR))->toBe([]);
});

it('al ejecutar borra los documentos con su archivo y los datos personales de la ficha', function () {
    epMundo('pendiente');

    app(EliminacionDeProveedor::class)->anonimizar(EP_TITULAR);

    expect(DB::table('ver_documentos')->count())->toBe(0);
    Storage::disk('local')->assertMissing('proveedores/1/documentos/licencia.pdf');
    $ficha = DB::table('prv_proveedores')->first();
    expect($ficha->razon_social)->toBe('Cuenta eliminada')->and($ficha->documento_fiscal)->toBeNull()->and($ficha->telefono)->toBeNull();
    expect(DB::table('prv_operadores')->where('id', 11)->value('licencia_numero'))->toBe('-');
});
