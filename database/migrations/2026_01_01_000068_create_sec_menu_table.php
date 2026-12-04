<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_menu` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_menu', function (Blueprint $table) {
            $table->id();
            $table->string('label', 150);
            $table->string('icono', 60);
            $table->string('ruta', 150)->nullable();
            $table->foreignId('padre_id')->nullable()->constrained('sec_menu')->restrictOnDelete();
            $table->integer('orden')->default(0);
            $table->foreignId('permission_id')->nullable()->constrained('sec_permission')->restrictOnDelete();
            $table->string('descripcion', 150)->nullable();
            $table->boolean('requiere_persona')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['padre_id'], 'sec_menu_padre_id_index');
            $table->index(['permission_id'], 'sec_menu_permission_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_menu');
    }
};
