<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_ofertas` — módulo NEG. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('neg_ofertas', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('proveedor_id')->constrained('prv_proveedores')->restrictOnDelete();
            $table->foreignId('equipo_id')->nullable()->constrained('flo_equipos')->restrictOnDelete();
            $table->smallInteger('numero');
            $table->string('autor', 10);
            $table->string('tipo', 16);
            $table->decimal('precio_ha', 14, 4);
            $table->decimal('monto_estimado', 14, 2);
            $table->string('estado', 12)->default('vigente');
            $table->boolean('es_definitiva')->default(false);
            $table->text('nota')->nullable();
            $table->foreignId('oferta_anterior_id')->nullable()->constrained('neg_ofertas')->restrictOnDelete();
            $table->dateTime('vence_en');
            $table->dateTime('respondida_en')->nullable();
            $table->decimal('distancia_km', 8, 2)->nullable();
            $table->text('motivo')->nullable();
            $table->string('justificacion_precio', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['equipo_id'], 'neg_ofertas_equipo_id_index');
            $table->index(['estado', 'vence_en'], 'neg_ofertas_estado_vence_en_index');
            $table->index(['oferta_anterior_id'], 'neg_ofertas_oferta_anterior_id_index');
            $table->index(['proveedor_id', 'estado'], 'neg_ofertas_proveedor_id_estado_index');
            $table->index(['solicitud_id', 'estado'], 'neg_ofertas_solicitud_id_estado_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('solicitud_id_aceptada')->nullable()->virtualAs('CASE WHEN `estado` = \'aceptada\' AND `deleted_at` IS NULL THEN `solicitud_id` END')->invisible();
            $table->unsignedBigInteger('solicitud_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `solicitud_id` END')->invisible();
            $table->unsignedBigInteger('proveedor_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `proveedor_id` END')->invisible();
            $table->smallInteger('numero_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `numero` END')->invisible();
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unsignedBigInteger('solicitud_id_vigente')->nullable()->virtualAs('CASE WHEN `estado` = \'vigente\' AND `deleted_at` IS NULL THEN `solicitud_id` END')->invisible();
            $table->unsignedBigInteger('proveedor_id_vigente')->nullable()->virtualAs('CASE WHEN `estado` = \'vigente\' AND `deleted_at` IS NULL THEN `proveedor_id` END')->invisible();
            $table->unique(['solicitud_id_aceptada'], 'neg_ofertas_solicitud_id_aceptada_unique');
            $table->unique(['solicitud_id_activo', 'proveedor_id_activo', 'numero_activo'], 'neg_ofertas_solicitud_proveedor_numero_activo_unique');
            $table->unique(['uuid_cliente_activo'], 'neg_ofertas_uuid_cliente_activo_unique');
            $table->unique(['solicitud_id_vigente', 'proveedor_id_vigente'], 'neg_ofertas_solicitud_id_proveedor_id_vigente_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}neg_ofertas`
            ADD CONSTRAINT `{$p}neg_ofertas_autor_check` CHECK (`autor` IN ('proveedor', 'cliente')),
            ADD CONSTRAINT `{$p}neg_ofertas_estado_check` CHECK (`estado` IN ('vigente', 'aceptada', 'reemplazada', 'rechazada', 'retirada', 'vencida', 'cerrada')),
            ADD CONSTRAINT `{$p}neg_ofertas_numero_check` CHECK ((numero >= 1)),
            ADD CONSTRAINT `{$p}neg_ofertas_precio_ha_check` CHECK ((precio_ha > 0)),
            ADD CONSTRAINT `{$p}neg_ofertas_tipo_check` CHECK (`tipo` IN ('acepta_propuesta', 'contraoferta'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('neg_ofertas');
    }
};
