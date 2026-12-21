<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `leg_documentos` — módulo LEG (nuevo, ADR 0099 punto 7: «Legal editable y aceptación previa»).
 *
 * Catálogo fijo de los documentos legales y de ayuda que el panel edita con versiones (`docs/decisiones/
 * 0099-sincronia-web-apps-el-servidor-decide-el-panel-ve-todo-y-las-oleadas-se-miden.md` §E): términos y
 * condiciones, política de privacidad, eliminación de cuenta, preguntas frecuentes y soporte. El contenido
 * versionado vive en `leg_versiones`; esta tabla solo identifica el documento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leg_documentos', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 40);
            $table->string('nombre');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();

            // Unicidad condicional (MariaDB no tiene índices parciales): ver el mismo patrón en `sec_aceptaciones`.
            $table->string('clave_activa', 40)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `clave` END')->invisible();
            $table->unique(['clave_activa'], 'leg_documentos_clave_activa_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}leg_documentos`
            ADD CONSTRAINT `{$p}leg_documentos_clave_check` CHECK (`clave` IN ('terminos', 'privacidad', 'eliminacion_cuenta', 'preguntas_frecuentes', 'soporte'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('leg_documentos');
    }
};
