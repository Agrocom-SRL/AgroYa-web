<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `per_equipo_recursos` — módulo PER. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('per_equipo_recursos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipo_trabajo_id')->constrained('per_equipos_trabajo')->restrictOnDelete();
            $table->string('recurso_tipo', 20);
            $table->unsignedBigInteger('recurso_id');
            $table->date('desde');
            $table->date('hasta')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['equipo_trabajo_id'], 'per_equipo_recursos_equipo_trabajo_id_index');
            $table->index(['recurso_tipo', 'recurso_id'], 'per_equipo_recursos_recurso_tipo_recurso_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}per_equipo_recursos`
            ADD CONSTRAINT `{$p}per_equipo_recursos_hasta_desde_check` CHECK (((hasta IS NULL) OR (hasta >= desde))),
            ADD CONSTRAINT `{$p}per_equipo_recursos_recurso_tipo_check` CHECK (`recurso_tipo` IN ('dron', 'vehiculo', 'generador', 'bateria'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('per_equipo_recursos');
    }
};
