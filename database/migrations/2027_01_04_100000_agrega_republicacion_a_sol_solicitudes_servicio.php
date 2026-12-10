<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Republicar una solicitud cancelada (ADR 0064): la copia nace como solicitud nueva y las dos quedan enlazadas.
 * `republicada_de_id` está en la copia y `republicada_en_id` en la cancelada de origen. El único sobre
 * `republicada_de_id` garantiza que una cancelada se republica una sola vez aunque dos intentos corran a la vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->unsignedBigInteger('republicada_de_id')->nullable();
            $table->unsignedBigInteger('republicada_en_id')->nullable();
            $table->unique(['republicada_de_id'], 'sol_solicitudes_servicio_republicada_de_id_unique');
        });

        // SQLite no agrega llaves foráneas con ALTER; en MariaDB sí.
        if (DB::getDriverName() === 'mariadb') {
            Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
                $table->foreign('republicada_de_id', 'sol_solicitudes_servicio_republicada_de_id_foreign')->references('id')->on('sol_solicitudes_servicio')->restrictOnDelete();
                $table->foreign('republicada_en_id', 'sol_solicitudes_servicio_republicada_en_id_foreign')->references('id')->on('sol_solicitudes_servicio')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            if (DB::getDriverName() === 'mariadb') {
                $table->dropForeign('sol_solicitudes_servicio_republicada_de_id_foreign');
                $table->dropForeign('sol_solicitudes_servicio_republicada_en_id_foreign');
            }

            $table->dropUnique('sol_solicitudes_servicio_republicada_de_id_unique');
            $table->dropColumn(['republicada_de_id', 'republicada_en_id']);
        });
    }
};
