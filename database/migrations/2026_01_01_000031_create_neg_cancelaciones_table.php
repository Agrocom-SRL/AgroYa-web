<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `neg_cancelaciones` — módulo NEG. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('neg_cancelaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->foreignId('proveedor_id')->nullable()->constrained('prv_proveedores')->restrictOnDelete();
            $table->string('parte', 10);
            $table->text('motivo');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['proveedor_id', 'created_at'], 'neg_cancelaciones_proveedor_id_created_at_index');
            $table->index(['solicitud_id'], 'neg_cancelaciones_solicitud_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}neg_cancelaciones`
            ADD CONSTRAINT `{$p}neg_cancelaciones_parte_check` CHECK (`parte` IN ('cliente', 'proveedor'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('neg_cancelaciones');
    }
};
