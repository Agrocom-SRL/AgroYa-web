<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_solicitud_avisos` — módulo NEG (ADR 0099, B). Un registro por cada aviso de «nueva solicitud» que sale a una cuenta de
 * operador: cuándo se avisó, cuándo llegó a la app, cuándo lo vio y cómo respondió. Único por solicitud, cuenta y ciclo
 * (`ciclo` 1 es el primer aviso; un relanzamiento abrirá el siguiente). `paso` es el escalón de la escalera de oleadas
 * (hoy un solo paso: se avisa a todos a la vez).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('neg_solicitud_avisos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('proveedor_id')->constrained('prv_proveedores')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->unsignedSmallInteger('ciclo')->default(1);
            $table->unsignedSmallInteger('paso')->default(1);
            $table->dateTime('avisado_en');
            $table->dateTime('entregado_en')->nullable();
            $table->dateTime('visto_en')->nullable();
            $table->dateTime('respondido_en')->nullable();
            $table->string('resultado', 12)->default('pendiente');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['solicitud_id', 'usuario_id', 'ciclo'], 'neg_solicitud_avisos_solicitud_usuario_ciclo_unique');
            $table->index(['usuario_id', 'resultado'], 'neg_solicitud_avisos_usuario_id_resultado_index');
            $table->index(['proveedor_id', 'avisado_en'], 'neg_solicitud_avisos_proveedor_id_avisado_en_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}neg_solicitud_avisos`
            ADD CONSTRAINT `{$p}neg_solicitud_avisos_resultado_check` CHECK (`resultado` IN ('pendiente', 'oferto', 'omitio', 'en_visto'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('neg_solicitud_avisos');
    }
};
