<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_mensajes` — módulo NEG. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('neg_mensajes', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('autor_usuario_id')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('autor_rol', 10);
            $table->string('texto', 1000);
            $table->dateTime('leido_en')->nullable();
            $table->string('tipo', 10)->default('texto');
            $table->string('evento', 40)->nullable();
            $table->string('archivo')->nullable();
            $table->string('hash', 64)->nullable();
            $table->integer('bytes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['solicitud_id', 'id'], 'neg_mensajes_solicitud_id_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['uuid_cliente_activo'], 'neg_mensajes_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}neg_mensajes`
            ADD CONSTRAINT `{$p}neg_mensajes_coherencia_check` CHECK ((((tipo = 'foto') = (archivo IS NOT NULL)) AND ((tipo = 'sistema') = (evento IS NOT NULL)) AND ((tipo = 'sistema') = (autor_rol = 'sistema')) AND ((autor_usuario_id IS NULL) = (tipo = 'sistema')))),
            ADD CONSTRAINT `{$p}neg_mensajes_autor_rol_check` CHECK (`autor_rol` IN ('cliente', 'proveedor', 'sistema')),
            ADD CONSTRAINT `{$p}neg_mensajes_tipo_check` CHECK (`tipo` IN ('texto', 'foto', 'sistema'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('neg_mensajes');
    }
};
