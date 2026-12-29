<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El operador es siempre una persona (ADR 0115): el proveedor `tercero` con un solo operador pasa a `independiente`; sus
 * drones, equipos, ofertas e historial cuelgan del mismo id y no cambian. Con varios operadores, sin operadores, o con un
 * titular distinto de su operador, no se convierte: lo lista `proveedores:revisar-terceros`. `down()` no revierte: ya no
 * se distinguen de los demás independientes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('prv_proveedores')->where('tipo', 'tercero')->whereNull('deleted_at')->orderBy('id')->get(['id', 'usuario_titular_id']) as $proveedor) {
            $operadores = DB::table('prv_operadores')->where('proveedor_id', $proveedor->id)->whereNull('deleted_at')->pluck('usuario_id');

            if ($operadores->count() !== 1) {
                continue;
            }

            $usuarioId = $operadores->first();

            if ($proveedor->usuario_titular_id !== null && (int) $proveedor->usuario_titular_id !== (int) $usuarioId) {
                continue;
            }

            // Un titular no puede tener dos proveedores vivos.
            if ($usuarioId === null || DB::table('prv_proveedores')->where('usuario_titular_id', $usuarioId)->where('id', '!=', $proveedor->id)->whereNull('deleted_at')->exists()) {
                continue;
            }

            DB::table('prv_proveedores')->where('id', $proveedor->id)->update(['tipo' => 'independiente', 'usuario_titular_id' => $usuarioId]);
        }
    }

    public function down(): void {}
};
