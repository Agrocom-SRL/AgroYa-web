<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `rcl_resoluciones` — módulo RCL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rcl_resoluciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reclamo_id')->constrained('rcl_reclamos')->restrictOnDelete();
            $table->smallInteger('ronda');
            $table->string('resultado', 20);
            $table->decimal('monto_reembolso', 14, 2)->default(0);
            $table->decimal('comision_ajuste', 14, 2)->default(0);
            $table->boolean('derivada_a_seguro')->default(false);
            $table->boolean('mala_fe_cliente')->default(false);
            $table->text('motivo');
            $table->foreignId('resuelta_por')->constrained('sec_usuarios')->restrictOnDelete();
            $table->dateTime('resuelta_en');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['reclamo_id', 'ronda'], 'rcl_resoluciones_reclamo_id_ronda_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}rcl_resoluciones`
            ADD CONSTRAINT `{$p}rcl_resoluciones_monto_reembolso_comision_ajuste_check` CHECK (((monto_reembolso >= 0) AND (comision_ajuste >= 0))),
            ADD CONSTRAINT `{$p}rcl_resoluciones_resultado_check` CHECK (`resultado` IN ('a_favor_cliente', 'a_favor_proveedor', 'parcial', 'sin_lugar'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('rcl_resoluciones');
    }
};
