<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_solicitudes_servicio` — módulo SOL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->id();
            $table->string('uuid_cliente', 36);
            $table->foreignId('cliente_id')->constrained('sol_clientes')->restrictOnDelete();
            $table->foreignId('terreno_id')->constrained('sol_terrenos')->restrictOnDelete();
            $table->string('tipo_aplicacion', 24);
            $table->decimal('hectareas_solicitadas', 12, 4);
            $table->string('cultivo', 80)->nullable();
            $table->text('producto_indicado');
            $table->string('aporta_producto', 10)->default('cliente');
            $table->date('ventana_desde')->nullable();
            $table->date('ventana_hasta')->nullable();
            $table->boolean('urgente')->default(false);
            $table->text('observaciones')->nullable();
            $table->decimal('tarifa_hectarea', 14, 4)->nullable();
            $table->decimal('monto_estimado', 14, 2)->nullable();
            $table->decimal('monto_final', 14, 2)->nullable();
            $table->string('estado', 24)->default('borrador');
            $table->foreignId('proveedor_id')->nullable()->constrained('prv_proveedores')->restrictOnDelete();
            $table->foreignId('equipo_id')->nullable()->constrained('flo_equipos')->restrictOnDelete();
            $table->dateTime('publicada_en')->nullable();
            $table->text('motivo_cancelacion')->nullable();
            $table->string('cancelada_por', 14)->nullable();
            $table->decimal('precio_ha_propuesto', 14, 4)->nullable();
            $table->decimal('precio_ha_acordado', 14, 4)->nullable();
            $table->unsignedBigInteger('oferta_adjudicada_id')->nullable();
            $table->decimal('hectareas_ejecutadas', 12, 4)->nullable();
            $table->decimal('porcentaje_avance', 5, 2)->default(0);
            $table->dateTime('vence_en')->nullable();
            $table->dateTime('adjudicada_en')->nullable();
            $table->dateTime('iniciada_en')->nullable();
            $table->dateTime('cierre_solicitado_en')->nullable();
            $table->dateTime('finalizada_en')->nullable();
            $table->dateTime('expirada_en')->nullable();
            $table->dateTime('ultimo_avance_en')->nullable();
            $table->foreignId('contacto_id')->nullable()->constrained('sol_cliente_contactos')->restrictOnDelete();
            $table->string('departamento_codigo', 2)->nullable();
            $table->string('provincia_codigo', 4)->nullable();
            $table->string('municipio', 120)->nullable();
            $table->string('comunidad', 120)->nullable();
            $table->string('justificacion_precio', 500)->nullable();
            $table->string('tipo_insumo', 10)->nullable();
            $table->json('productos')->nullable();
            $table->smallInteger('numero_aplicaciones')->nullable();
            $table->date('fecha_limite')->nullable();
            $table->string('motivo_urgencia', 20)->nullable();
            $table->string('limpieza', 20)->nullable();
            $table->decimal('distancia_hacienda_km', 8, 2)->nullable();
            $table->string('rescindida_por', 10)->nullable();
            $table->text('motivo_rescision')->nullable();
            $table->dateTime('rescindida_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->foreign('departamento_codigo', 'sol_solicitudes_servicio_departamento_codigo_foreign')->references('codigo')->on('sol_departamentos')->onDelete('restrict');
            $table->foreign(['departamento_codigo', 'provincia_codigo'], 'sol_solicitudes_servicio_departamento_provincia_foreign')->references(['departamento_codigo', 'codigo'])->on('sol_provincias')->onDelete('restrict');
            $table->index(['departamento_codigo'], 'sol_solicitudes_servicio_departamento_codigo_index');
            $table->index(['cliente_id', 'estado'], 'sol_solicitudes_servicio_cliente_id_estado_index');
            $table->index(['equipo_id'], 'sol_solicitudes_servicio_equipo_id_index');
            $table->index(['estado', 'vence_en'], 'sol_solicitudes_servicio_estado_vence_en_index');
            $table->index(['estado', 'ventana_desde'], 'sol_solicitudes_servicio_estado_ventana_desde_index');
            $table->index(['proveedor_id'], 'sol_solicitudes_servicio_proveedor_id_index');
            $table->index(['terreno_id'], 'sol_solicitudes_servicio_terreno_id_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('uuid_cliente_activo', 36)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `uuid_cliente` END')->invisible();
            $table->unique(['uuid_cliente_activo'], 'sol_solicitudes_servicio_uuid_cliente_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sol_solicitudes_servicio`
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_aporta_producto_check` CHECK (`aporta_producto` IN ('cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_cancelacion_check` CHECK (((estado <> 'cancelada') OR ((motivo_cancelacion IS NOT NULL) AND (cancelada_por IS NOT NULL)))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_cancelada_por_check` CHECK (((cancelada_por IS NULL) OR `cancelada_por` IN ('cliente', 'proveedor', 'administrador', 'sistema'))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_distancia_hacienda_km_check` CHECK (((distancia_hacienda_km IS NULL) OR (distancia_hacienda_km >= 0))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_estado_check` CHECK (`estado` IN ('borrador', 'abierta', 'con_ofertas', 'adjudicada', 'en_ejecucion', 'finalizada', 'calificada', 'cancelada', 'expirada', 'en_reclamo')),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_hectareas_solicitadas_check` CHECK ((hectareas_solicitadas > 0)),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_limpieza_check` CHECK (((limpieza IS NULL) OR `limpieza` IN ('limpio', 'algunos_obstaculos', 'muchos_obstaculos'))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_motivo_urgencia_check` CHECK (((motivo_urgencia IS NULL) OR `motivo_urgencia` IN ('plaga', 'siembra', 'cosecha', 'clima', 'otro'))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_numero_aplicaciones_check` CHECK (((numero_aplicaciones IS NULL) OR (numero_aplicaciones >= 1))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_provincia_departamento_check` CHECK (((provincia_codigo IS NULL) OR (departamento_codigo IS NOT NULL))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_rescindida_por_check` CHECK (((rescindida_por IS NULL) OR `rescindida_por` IN ('cliente', 'proveedor'))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_tipo_aplicacion_check` CHECK (`tipo_aplicacion` IN ('herbicida', 'insecticida', 'fungicida', 'fertilizante_foliar', 'desecante', 'otro')),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_tipo_insumo_check` CHECK (((tipo_insumo IS NULL) OR `tipo_insumo` IN ('liquido', 'solido'))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_urgencia_check` CHECK ((urgente OR ((fecha_limite IS NULL) AND (motivo_urgencia IS NULL)))),
            ADD CONSTRAINT `{$p}sol_solicitudes_servicio_ventana_check` CHECK ((ventana_hasta >= ventana_desde))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_solicitudes_servicio');
    }
};
