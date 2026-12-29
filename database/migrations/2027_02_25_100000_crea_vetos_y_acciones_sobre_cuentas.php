<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vetos y registro de las decisiones de un administrador sobre una cuenta (ADR 0116). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_vetos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('motivo', 255);
            $table->unsignedBigInteger('vetada_por');
            $table->dateTime('vetada_en');
            $table->dateTime('vence_en');
            // A qué vuelve la cuenta al quitar el veto.
            $table->boolean('estaba_activa')->default(true);
            $table->dateTime('retirado_en')->nullable();
            $table->unsignedBigInteger('retirado_por')->nullable();
            $table->string('motivo_retiro', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
        });
        Schema::create('sec_veto_identificadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('veto_id')->constrained('sec_vetos')->cascadeOnDelete();
            $table->string('clase', 10);
            $table->string('version', 4);
            $table->char('huella', 64);
            $table->index(['huella'], 'sec_veto_identificadores_huella_index');
        });
        Schema::create('ind_acciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->cascadeOnDelete();
            $table->string('sujeto_tipo', 10);
            $table->unsignedBigInteger('sujeto_id');
            $table->string('accion', 20);
            $table->unsignedBigInteger('actor_usuario_id');
            $table->string('motivo', 255)->nullable();
            $table->string('texto', 500)->nullable();
            $table->uuid('clave')->nullable()->unique('ind_acciones_clave_unique');
            $table->dateTime('hasta')->nullable();
            $table->dateTime('cumplida_en')->nullable();
            // Si el veto fue quien suspendió la ficha.
            $table->boolean('suspendio')->default(false);
            $table->string('marca', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['accion', 'hasta'], 'ind_acciones_accion_hasta_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ind_acciones');
        Schema::dropIfExists('sec_veto_identificadores');
        Schema::dropIfExists('sec_vetos');
    }
};
