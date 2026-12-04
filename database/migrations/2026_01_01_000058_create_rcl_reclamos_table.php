<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `rcl_reclamos` — módulo RCL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rcl_reclamos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->unsignedBigInteger('cliente_id');
            $table->unsignedBigInteger('cliente_usuario_id');
            $table->unsignedBigInteger('proveedor_id')->nullable();
            $table->string('abierta_por_rol', 10);
            $table->foreignId('abierta_por_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('motivo', 30);
            $table->text('detalle');
            $table->decimal('monto_en_reclamo', 14, 2);
            $table->string('estado', 12)->default('abierta');
            $table->smallInteger('ronda')->default(1);
            $table->boolean('movio_solicitud')->default(false);
            $table->unsignedBigInteger('atendida_por')->nullable();
            $table->dateTime('responde_antes_de')->nullable();
            $table->dateTime('apelable_hasta')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['cliente_usuario_id', 'id'], 'rcl_reclamos_cliente_usuario_id_id_index');
            $table->index(['estado', 'id'], 'rcl_reclamos_estado_id_index');
            $table->index(['proveedor_id', 'id'], 'rcl_reclamos_proveedor_id_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('solicitud_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `solicitud_id` END')->invisible();
            $table->unique(['solicitud_id_activo'], 'rcl_reclamos_solicitud_id_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}rcl_reclamos`
            ADD CONSTRAINT `{$p}rcl_reclamos_estado_check` CHECK (`estado` IN ('abierta', 'en_revision', 'resuelta', 'retirada')),
            ADD CONSTRAINT `{$p}rcl_reclamos_monto_en_reclamo_check` CHECK ((monto_en_reclamo > 0)),
            ADD CONSTRAINT `{$p}rcl_reclamos_abierta_por_rol_check` CHECK (`abierta_por_rol` IN ('cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}rcl_reclamos_ronda_check` CHECK (`ronda` IN (1, 2))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('rcl_reclamos');
    }
};
