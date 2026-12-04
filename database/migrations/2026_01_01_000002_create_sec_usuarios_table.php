<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_usuarios` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_usuarios', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('username', 50);
            $table->string('password');
            $table->string('type', 10)->default('interno');
            $table->foreignId('persona_id')->nullable()->constrained('sec_personas', 'id', 'sec_usuarios_persona_id_foreign')->restrictOnDelete();
            $table->boolean('state')->default(true);
            $table->string('email', 150)->nullable();
            $table->string('remember_token', 100)->nullable();
            $table->string('foto_perfil_ref')->nullable();
            $table->string('tipo_cuenta', 10)->default('panel');
            $table->string('telefono', 20)->nullable();
            $table->dateTime('telefono_verificado_en')->nullable();
            $table->unsignedBigInteger('telefono_verificado_por')->nullable();
            $table->dateTime('email_verificado_en')->nullable();
            $table->unsignedBigInteger('persona_legada_id')->nullable();
            $table->boolean('persona_datos_difieren')->default(false);
            $table->dateTime('mayoria_declarada_en')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['tipo_cuenta'], 'sec_usuarios_tipo_cuenta_index');

            // Unicidad condicional (MariaDB no tiene índices parciales): cada columna generada
            // vale la clave cuando la condición se cumple y NULL si no; NULL nunca choca en un UNIQUE.
            // En MariaDB son invisibles: no aparecen en `SELECT *` ni en los modelos.
            $table->string('email_activo', 150)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `email` END')->invisible();
            $table->string('tipo_cuenta_activo', 10)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `tipo_cuenta` END')->invisible();
            $table->unsignedBigInteger('persona_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `persona_id` END')->invisible();
            $table->string('telefono_activo', 20)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `telefono` END')->invisible();
            $table->string('username_activo', 50)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `username` END')->invisible();
            $table->unique(['email_activo', 'tipo_cuenta_activo'], 'sec_usuarios_email_tipo_cuenta_activo_unique');
            $table->unique(['persona_id_activo', 'tipo_cuenta_activo'], 'sec_usuarios_persona_id_tipo_cuenta_activo_unique');
            $table->unique(['telefono_activo', 'tipo_cuenta_activo'], 'sec_usuarios_telefono_tipo_cuenta_activo_unique');
            $table->unique(['username_activo'], 'sec_usuarios_username_activo_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sec_usuarios`
            ADD CONSTRAINT `{$p}sec_usuarios_tipo_cuenta_check` CHECK (`tipo_cuenta` IN ('panel', 'cliente', 'proveedor')),
            ADD CONSTRAINT `{$p}sec_usuarios_type_check` CHECK (`type` IN ('interno', 'cliente'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_usuarios');
    }
};
