<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `rcl_mensajes` — módulo RCL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rcl_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reclamo_id')->constrained('rcl_reclamos')->restrictOnDelete();
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('autor_rol', 10);
            $table->string('tipo', 12)->default('mensaje');
            $table->text('texto');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['reclamo_id', 'id'], 'rcl_mensajes_reclamo_id_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}rcl_mensajes`
            ADD CONSTRAINT `{$p}rcl_mensajes_autor_rol_check` CHECK (`autor_rol` IN ('cliente', 'proveedor', 'soporte')),
            ADD CONSTRAINT `{$p}rcl_mensajes_tipo_check` CHECK (`tipo` IN ('mensaje', 'informacion', 'apelacion'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('rcl_mensajes');
    }
};
