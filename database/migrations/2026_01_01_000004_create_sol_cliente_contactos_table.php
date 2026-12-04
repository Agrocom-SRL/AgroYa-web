<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_cliente_contactos` — módulo SOL. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_cliente_contactos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('sol_clientes')->restrictOnDelete();
            $table->string('nombre', 150);
            $table->string('telefono', 30);
            $table->string('cargo', 80)->nullable();
            $table->boolean('es_principal')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['cliente_id', 'deleted_at'], 'sol_cliente_contactos_cliente_id_deleted_at_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('cliente_id_principal')->nullable()->virtualAs('CASE WHEN `es_principal` = 1 AND `deleted_at` IS NULL THEN `cliente_id` END')->invisible();
            $table->unique(['cliente_id_principal'], 'sol_cliente_contactos_cliente_id_principal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_cliente_contactos');
    }
};
