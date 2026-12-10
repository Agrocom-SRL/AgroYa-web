<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Versiones de un documento (ADR 0073). Cada fila de `prv_documentos` es una versión de un requisito (sujeto, tipo, página):
 *
 * - `reemplaza_a_id`: la versión vigente (aprobada) que esta versión pide reemplazar. Mientras está `en_revision` la vigente
 *   sigue valiendo; si se aprueba, la vigente pasa a `archivado`.
 * - `pagina`: cuántas páginas admite un requisito (anverso y reverso hoy son dos tipos; un requisito con varias páginas
 *   usaría 1..N). Por defecto 1.
 * - `origen_subida`: quién subió la versión, `usuario` (la app) u `oficina` (el panel); `subido_por` dice quién.
 * - `anulado_en`/`anulado_por` y `archivado_en`: cuándo y quién retiró la versión, y cuándo la reemplazó otra.
 * - El estado admite `anulado` y `archivado` (historia). Quién verificó ya estaba: `revisado_por` y `revisado_en`.
 */
return new class extends Migration
{
    private const array ESTADOS_ANTERIORES = ['en_revision', 'aprobado', 'rechazado', 'vencido'];

    private const array ESTADOS = [...self::ESTADOS_ANTERIORES, 'anulado', 'archivado'];

    public function up(): void
    {
        Schema::table('prv_documentos', function (Blueprint $table) {
            $table->unsignedBigInteger('reemplaza_a_id')->nullable()->after('tipo');
            $table->unsignedTinyInteger('pagina')->default(1)->after('reemplaza_a_id');
            $table->string('origen_subida', 10)->default('usuario')->after('subido_por');
            $table->unsignedBigInteger('anulado_por')->nullable()->after('motivo_rechazo');
            $table->dateTime('anulado_en')->nullable()->after('anulado_por');
            $table->dateTime('archivado_en')->nullable()->after('anulado_en');
            $table->index('reemplaza_a_id', 'prv_documentos_reemplaza_a_id_index');
        });

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $lista = static fn (array $valores): string => implode(', ', array_map(static fn (string $valor): string => "'{$valor}'", $valores));

        // Si se borra la versión vigente (eliminación de la cuenta), la que la reemplazaba queda sin referencia, no se bloquea el borrado.
        DB::statement("ALTER TABLE `{$p}prv_documentos` ADD CONSTRAINT `{$p}prv_documentos_reemplaza_a_id_foreign` FOREIGN KEY (`reemplaza_a_id`) REFERENCES `{$p}prv_documentos` (`id`) ON DELETE SET NULL");
        DB::statement("ALTER TABLE `{$p}prv_documentos` DROP CONSTRAINT `{$p}prv_documentos_estado_check`");
        DB::statement("ALTER TABLE `{$p}prv_documentos` ADD CONSTRAINT `{$p}prv_documentos_estado_check` CHECK (`estado` IN ({$lista(self::ESTADOS)})), ADD CONSTRAINT `{$p}prv_documentos_origen_subida_check` CHECK (`origen_subida` IN ('usuario', 'oficina')), ADD CONSTRAINT `{$p}prv_documentos_pagina_check` CHECK (`pagina` BETWEEN 1 AND 10)");
    }

    public function down(): void
    {
        // La historia no cabe en el esquema anterior: lo anulado queda como rechazado y lo archivado como vencido (ambos terminales).
        DB::table('prv_documentos')->where('estado', 'anulado')->update(['estado' => 'rechazado']);
        DB::table('prv_documentos')->where('estado', 'archivado')->update(['estado' => 'vencido']);

        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            $lista = implode(', ', array_map(static fn (string $valor): string => "'{$valor}'", self::ESTADOS_ANTERIORES));

            DB::statement("ALTER TABLE `{$p}prv_documentos` DROP FOREIGN KEY `{$p}prv_documentos_reemplaza_a_id_foreign`");
            DB::statement("ALTER TABLE `{$p}prv_documentos` DROP CONSTRAINT `{$p}prv_documentos_estado_check`, DROP CONSTRAINT `{$p}prv_documentos_origen_subida_check`, DROP CONSTRAINT `{$p}prv_documentos_pagina_check`");
            DB::statement("ALTER TABLE `{$p}prv_documentos` ADD CONSTRAINT `{$p}prv_documentos_estado_check` CHECK (`estado` IN ({$lista}))");
        }

        Schema::table('prv_documentos', function (Blueprint $table) {
            $table->dropIndex('prv_documentos_reemplaza_a_id_index');
            $table->dropColumn(['reemplaza_a_id', 'pagina', 'origen_subida', 'anulado_por', 'anulado_en', 'archivado_en']);
        });
    }
};
