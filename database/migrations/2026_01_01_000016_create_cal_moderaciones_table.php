<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `cal_moderaciones` — módulo CAL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_moderaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calificacion_id')->constrained('cal_calificaciones')->restrictOnDelete();
            $table->string('estado_anterior', 14);
            $table->string('estado_nuevo', 14);
            $table->string('causa', 30)->nullable();
            $table->text('motivo');
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('autor_rol', 14);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['calificacion_id', 'id'], 'cal_moderaciones_calificacion_id_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}cal_moderaciones`
            ADD CONSTRAINT `{$p}cal_moderaciones_estado_anterior_estado_nuevo_check` CHECK ((`estado_anterior` IN ('visible', 'en_moderacion', 'oculta') AND `estado_nuevo` IN ('visible', 'en_moderacion', 'oculta'))),
            ADD CONSTRAINT `{$p}cal_moderaciones_autor_rol_check` CHECK (`autor_rol` IN ('administrador', 'proveedor'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_moderaciones');
    }
};
