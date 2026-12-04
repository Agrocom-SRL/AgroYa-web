<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `prv_documentos` — módulo PRV. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prv_documentos', function (Blueprint $table) {
            $table->id();
            $table->string('sujeto_tipo', 12);
            $table->unsignedBigInteger('sujeto_id');
            $table->string('tipo', 30);
            $table->string('archivo_ref');
            $table->string('nombre_original', 150)->nullable();
            $table->string('mime', 60);
            $table->unsignedBigInteger('bytes');
            $table->date('vence_en')->nullable();
            $table->string('estado', 12)->default('en_revision');
            $table->foreignId('subido_por')->constrained('sec_usuarios')->restrictOnDelete();
            $table->foreignId('revisado_por')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('revisado_en')->nullable();
            $table->text('motivo_rechazo')->nullable();
            $table->date('aviso_30_en')->nullable();
            $table->date('aviso_7_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['estado', 'vence_en'], 'prv_documentos_estado_vence_en_index');
            $table->index(['sujeto_tipo', 'sujeto_id', 'tipo'], 'prv_documentos_sujeto_tipo_sujeto_id_tipo_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}prv_documentos`
            ADD CONSTRAINT `{$p}prv_documentos_estado_check` CHECK (`estado` IN ('en_revision', 'aprobado', 'rechazado', 'vencido')),
            ADD CONSTRAINT `{$p}prv_documentos_sujeto_tipo_check` CHECK ((`sujeto_tipo` IN ('proveedor', 'operador', 'auxiliar', 'dron'))),
            ADD CONSTRAINT `{$p}prv_documentos_tipo_check` CHECK (`tipo` IN ('selfie', 'cedula_anverso', 'cedula_reverso', 'licencia_conducir', 'habilitacion_dron', 'seguro_responsabilidad', 'registro_dron', 'certificado_fumigacion', 'antecedentes', 'otro'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('prv_documentos');
    }
};
