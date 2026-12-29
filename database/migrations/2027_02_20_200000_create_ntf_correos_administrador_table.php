<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lo pendiente de avisar por correo al administrador (ADR 0110). Solo identificadores: ningún dato personal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ntf_correos_administrador', function (Blueprint $table): void {
            $table->id();
            $table->string('clave', 190)->unique();
            $table->string('grupo', 190);
            $table->string('tipo', 60);
            $table->unsignedBigInteger('actor_usuario_id')->nullable();
            $table->string('recurso_tipo', 40);
            $table->unsignedBigInteger('recurso_id');
            $table->dateTime('enviado_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['grupo', 'enviado_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ntf_correos_administrador');
    }
};
