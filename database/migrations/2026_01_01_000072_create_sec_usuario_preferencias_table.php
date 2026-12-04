<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_usuario_preferencias` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_usuario_preferencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('tema', 10)->default('claro');
            $table->string('idioma', 5)->default('es');
            $table->foreignId('rol_preferido_id')->nullable()->constrained('sec_roles')->restrictOnDelete();
            $table->foreignId('ultimo_rol_id')->nullable()->constrained('sec_roles')->restrictOnDelete();
            $table->string('zona_horaria', 64)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->unsignedBigInteger('usuario_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `usuario_id` END')->invisible();
            $table->unique(['usuario_id_activo'], 'sec_usuario_preferencias_usuario_id_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sec_usuario_preferencias`
            ADD CONSTRAINT `{$p}sec_usuario_preferencias_tema_check` CHECK (`tema` IN ('claro', 'oscuro'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_usuario_preferencias');
    }
};
