<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `plt_bitacoras` — módulo PLT. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plt_bitacoras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tabla', 63);
            $table->unsignedBigInteger('registro_id');
            $table->string('accion', 20);
            $table->json('antes')->nullable();
            $table->json('despues')->nullable();
            $table->string('zona_horaria', 64)->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->index(['tabla', 'created_at'], 'plt_bitacoras_tabla_created_at_index');
            $table->index(['tabla', 'registro_id'], 'plt_bitacoras_tabla_registro_id_index');
            $table->index(['usuario_id'], 'plt_bitacoras_usuario_id_index');
            $table->index(['usuario_id', 'created_at'], 'plt_bitacoras_usuario_id_created_at_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}plt_bitacoras`
            ADD CONSTRAINT `{$p}plt_bitacoras_accion_check` CHECK (`accion` IN ('creado', 'actualizado', 'eliminado', 'descargado'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('plt_bitacoras');
    }
};
