<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_vistas_como` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_vistas_como', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tipo', 10);
            $table->foreignId('rol_id')->nullable()->constrained('sec_roles')->restrictOnDelete();
            $table->dateTime('iniciada_en');
            $table->dateTime('finalizada_en')->nullable();
            $table->string('motivo_fin', 20)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['admin_usuario_id'], 'sec_vistas_como_admin_usuario_id_index');
            $table->index(['usuario_id'], 'sec_vistas_como_usuario_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sec_vistas_como`
            ADD CONSTRAINT `{$p}sec_vistas_como_finalizada_en_motivo_fin_check` CHECK (((finalizada_en IS NULL) = (motivo_fin IS NULL))),
            ADD CONSTRAINT `{$p}sec_vistas_como_admin_usuario_id_usuario_id_check` CHECK ((admin_usuario_id <> usuario_id)),
            ADD CONSTRAINT `{$p}sec_vistas_como_motivo_fin_check` CHECK (`motivo_fin` IN ('manual', 'invalidada')),
            ADD CONSTRAINT `{$p}sec_vistas_como_tipo_rol_id_check` CHECK (((tipo = 'interno') = (rol_id IS NOT NULL))),
            ADD CONSTRAINT `{$p}sec_vistas_como_tipo_check` CHECK (`tipo` IN ('interno', 'cliente'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_vistas_como');
    }
};
