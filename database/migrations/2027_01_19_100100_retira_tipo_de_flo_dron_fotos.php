<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las fotos del dron dejan de tener tipo (ADR 0091): el proveedor sube las que quiera, sin etiqueta. Sus valores ya
 * quedaron en `respaldo_flo_dron_fotos` (migración anterior, invariante 15). En MariaDB se quita primero el CHECK
 * del tipo. `down()` devuelve la columna nullable con los valores del respaldo y el CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Ya aplicada (las pruebas pueden levantar el esquema dos veces): nada que quitar.
        if (! Schema::hasColumn('flo_dron_fotos', 'tipo')) {
            return;
        }

        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}flo_dron_fotos` DROP CONSTRAINT `{$p}flo_dron_fotos_tipo_check`");
        }

        Schema::table('flo_dron_fotos', function (Blueprint $table) {
            $table->dropColumn('tipo');
        });
    }

    public function down(): void
    {
        Schema::table('flo_dron_fotos', function (Blueprint $table) {
            $table->string('tipo', 16)->nullable()->after('dron_id');
        });

        DB::table('respaldo_flo_dron_fotos')->orderBy('id')->each(function (object $fila) {
            DB::table('flo_dron_fotos')->where('id', $fila->foto_id)->update(['tipo' => $fila->tipo]);
        });

        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}flo_dron_fotos` ADD CONSTRAINT `{$p}flo_dron_fotos_tipo_check` CHECK (`tipo` IN ('frontal', 'lateral', 'placa_serie', 'otra'))");
        }
    }
};
