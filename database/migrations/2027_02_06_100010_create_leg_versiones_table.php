<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `leg_versiones` — módulo LEG. Una fila por versión de un documento legal (`leg_documentos`), inmutable una
 * vez publicada (invariante 2 de `CLAUDE.md`, en espíritu: corregir un texto publicado es una versión nueva,
 * nunca un `UPDATE` sobre ella): lo exige el caso de uso (`App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento`
 * / `GuardarBorradorDeDocumento`), no un CHECK — un borrador (`publicada_en` NULL) sí se reescribe mientras se edita.
 *
 * `contenido` es un JSON con la forma `{titulo, titulo_pestana?, introduccion[], secciones[{titulo, parrafos?,
 * items?, preguntas?, condicionales?, parrafos_finales?}]}`, la misma que hoy tienen `lang/es/legal.php` (términos
 * y privacidad) y los grupos de preguntas de `lang/es/sitio.php` — se reutiliza para los cinco documentos.
 *
 * `version` es `AAAA-N` (año y número de versión del documento en ese año), única por documento.
 * `vigente_desde` y `publicada_en`/`publicada_por` solo se completan al publicar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leg_versiones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('documento_id')->constrained('leg_documentos')->restrictOnDelete();
            $table->string('version', 20);
            $table->json('contenido');
            $table->date('vigente_desde')->nullable();
            $table->dateTime('publicada_en')->nullable();
            $table->unsignedBigInteger('publicada_por')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['documento_id', 'publicada_en'], 'leg_versiones_documento_id_publicada_en_index');

            // Unicidad condicional, mismo patrón que `sec_aceptaciones`.
            $table->unsignedBigInteger('documento_id_activo')->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `documento_id` END')->invisible();
            $table->string('version_activa', 20)->nullable()->virtualAs('CASE WHEN `deleted_at` IS NULL THEN `version` END')->invisible();
            $table->unique(['documento_id_activo', 'version_activa'], 'leg_versiones_documento_id_version_activa_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leg_versiones');
    }
};
