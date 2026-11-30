<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Constancia de la aceptación de los documentos legales (ADR 0046, punto 31; `docs/politicas/legal.md`): qué versión
 * de los términos y de la política de privacidad aceptó cada cuenta, cuándo y desde qué app. Solo se inserta: aceptar
 * una versión nueva es otra fila, nunca se sobrescribe la anterior. Única por cuenta, documento y versión entre las
 * filas vivas. Al eliminar la cuenta se conserva sin el identificador del dispositivo (`eliminacion_de_cuenta.md`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sec_aceptaciones')) {
            return;
        }

        Schema::create('sec_aceptaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_id');
            $table->string('documento', 12);
            $table->string('version', 20);
            $table->timestamp('aceptado_en');
            $table->string('app', 12);
            $table->string('uuid_dispositivo', 64)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['usuario_id', 'documento'], 'sec_aceptaciones_cuenta_documento');
            $table->foreign('usuario_id')->references('id')->on('sec_user')->restrictOnDelete();
        });

        $prefijo = DB::getTablePrefix();

        DB::statement(<<<SQL
            CREATE UNIQUE INDEX {$prefijo}sec_aceptaciones_unica
            ON {$prefijo}sec_aceptaciones (usuario_id, documento, version)
            WHERE deleted_at IS NULL
        SQL);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<SQL
                ALTER TABLE {$prefijo}sec_aceptaciones
                ADD CONSTRAINT {$prefijo}sec_aceptaciones_documento_chk
                CHECK (documento IN ('terminos', 'privacidad'))
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_aceptaciones');
    }
};
