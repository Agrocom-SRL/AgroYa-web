<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El operador deja de tener licencia y categoría de habilitación (ADR 0054 enmendado, ADR 0101): toda cuenta de
 * campo es operador, sin esos datos. Sus valores ya quedaron en `respaldo_prv_operadores_licencias` (migración
 * anterior, invariante 15). `down()` las vuelve a agregar, nulables, y restaura los valores del respaldo.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Ya aplicada (las pruebas pueden levantar el esquema dos veces): nada que quitar.
        if (! Schema::hasColumn('prv_operadores', 'licencia_numero')) {
            return;
        }

        Schema::table('prv_operadores', function (Blueprint $table) {
            $table->dropColumn(['licencia_numero', 'licencia_vence', 'categoria_habilitacion']);
        });
    }

    public function down(): void
    {
        Schema::table('prv_operadores', function (Blueprint $table) {
            $table->string('licencia_numero', 40)->nullable()->after('usuario_id');
            $table->date('licencia_vence')->nullable()->after('licencia_numero');
            $table->string('categoria_habilitacion', 40)->nullable()->after('licencia_vence');
        });

        if (! Schema::hasTable('respaldo_prv_operadores_licencias')) {
            return;
        }

        DB::table('respaldo_prv_operadores_licencias')->orderBy('id')->each(function (object $fila) {
            DB::table('prv_operadores')->where('id', $fila->operador_id)->update([
                'licencia_numero' => $fila->licencia_numero,
                'licencia_vence' => $fila->licencia_vence,
                'categoria_habilitacion' => $fila->categoria_habilitacion,
            ]);
        });
    }
};
