<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `mez_mezcla_detalles` — módulo MEZ. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mez_mezcla_detalles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mezcla_id')->constrained('mez_mezclas')->cascadeOnDelete();
            $table->foreignId('producto_id')->constrained('mez_productos')->restrictOnDelete();
            $table->decimal('cantidad', 10, 2);
            $table->string('unidad', 10);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['mezcla_id'], 'mez_mezcla_detalles_mezcla_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}mez_mezcla_detalles`
            ADD CONSTRAINT `{$p}mez_mezcla_detalles_cantidad_check` CHECK ((cantidad > 0))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('mez_mezcla_detalles');
    }
};
