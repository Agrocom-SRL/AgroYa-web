<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0100, fase F-B: `prv_documentos` pasa a `ver_documentos`, del módulo `Verificacion` (ADR 0096,
 * punto 5). Solo renombra: no agrega ni quita columnas ni filas, así que no hay nada que copiar a
 * `respaldo_*` (invariante 15 de CLAUDE.md) — un `RENAME TABLE` no pierde datos. Se renombran también
 * sus índices, claves foráneas y CHECK para que empiecen con `ver_documentos_`, según
 * `docs/base-de-datos/convencion.md`; MariaDB no los renombra solo al renombrar la tabla.
 *
 * `down()` es la inversa exacta: vuelve a `prv_documentos` con los nombres de antes.
 *
 * `ver_documentos_sujeto_tipo_check` admite todavía `proveedor`: al renombrar, los documentos de una base con
 * datos siguen con ese valor, y los trasladan a `operador` las migraciones posteriores (`2027_02_05_100200`,
 * `2027_02_06_100100` y `2027_02_10_100000`). Lo retira después `2027_02_13_100000`. Retirarlo acá hacía fallar
 * el despliegue con la tabla ya renombrada y sin sus CHECK.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Idempotente: si `ver_documentos` ya existe, el renombre ya corrió (y las pruebas de
        // `Tests\Soporte\Esquema` migran dos veces en el mismo test; un `prv_documentos` recreado
        // después del primer renombre no debe disparar un segundo `RENAME TABLE`).
        if (Schema::hasTable('ver_documentos') || ! Schema::hasTable('prv_documentos')) {
            return;
        }

        Schema::rename('prv_documentos', 'ver_documentos');

        Schema::table('ver_documentos', function (Blueprint $table): void {
            $table->renameIndex('prv_documentos_estado_vence_en_index', 'ver_documentos_estado_vence_en_index');
            $table->renameIndex('prv_documentos_sujeto_tipo_sujeto_id_tipo_index', 'ver_documentos_sujeto_tipo_sujeto_id_tipo_index');
            $table->renameIndex('prv_documentos_reemplaza_a_id_index', 'ver_documentos_reemplaza_a_id_index');
        });

        // Las claves foráneas y los CHECK son únicos en toda la base y llevan DB_TABLE_PREFIX
        // (docs/base-de-datos/convencion.md); SQLite (las pruebas) no los nombra ni los valida.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();

        DB::statement("ALTER TABLE `{$p}ver_documentos` DROP FOREIGN KEY `{$p}prv_documentos_subido_por_foreign`");
        DB::statement("ALTER TABLE `{$p}ver_documentos` ADD CONSTRAINT `{$p}ver_documentos_subido_por_foreign` FOREIGN KEY (`subido_por`) REFERENCES `{$p}sec_usuarios` (`id`) ON DELETE RESTRICT");

        DB::statement("ALTER TABLE `{$p}ver_documentos` DROP FOREIGN KEY `{$p}prv_documentos_revisado_por_foreign`");
        DB::statement("ALTER TABLE `{$p}ver_documentos` ADD CONSTRAINT `{$p}ver_documentos_revisado_por_foreign` FOREIGN KEY (`revisado_por`) REFERENCES `{$p}sec_usuarios` (`id`) ON DELETE RESTRICT");

        DB::statement("ALTER TABLE `{$p}ver_documentos` DROP FOREIGN KEY `{$p}prv_documentos_reemplaza_a_id_foreign`");
        DB::statement("ALTER TABLE `{$p}ver_documentos` ADD CONSTRAINT `{$p}ver_documentos_reemplaza_a_id_foreign` FOREIGN KEY (`reemplaza_a_id`) REFERENCES `{$p}ver_documentos` (`id`) ON DELETE SET NULL");

        DB::statement("ALTER TABLE `{$p}ver_documentos`
            DROP CONSTRAINT `{$p}prv_documentos_estado_check`,
            DROP CONSTRAINT `{$p}prv_documentos_sujeto_tipo_check`,
            DROP CONSTRAINT `{$p}prv_documentos_tipo_check`,
            DROP CONSTRAINT `{$p}prv_documentos_origen_subida_check`,
            DROP CONSTRAINT `{$p}prv_documentos_pagina_check`");

        DB::statement("ALTER TABLE `{$p}ver_documentos`
            ADD CONSTRAINT `{$p}ver_documentos_estado_check` CHECK (`estado` IN ('en_revision', 'aprobado', 'rechazado', 'vencido', 'anulado', 'archivado')),
            ADD CONSTRAINT `{$p}ver_documentos_sujeto_tipo_check` CHECK (`sujeto_tipo` IN ('proveedor', 'operador', 'auxiliar', 'dron', 'cliente')),
            ADD CONSTRAINT `{$p}ver_documentos_tipo_check` CHECK (`tipo` IN ('selfie', 'cedula_anverso', 'cedula_reverso', 'licencia_conducir', 'habilitacion_dron', 'seguro_responsabilidad', 'registro_dron', 'certificado_fumigacion', 'antecedentes', 'otro', 'documento_identidad')),
            ADD CONSTRAINT `{$p}ver_documentos_origen_subida_check` CHECK (`origen_subida` IN ('usuario', 'oficina')),
            ADD CONSTRAINT `{$p}ver_documentos_pagina_check` CHECK (`pagina` BETWEEN 1 AND 10)");
    }

    public function down(): void
    {
        // Simétrico a `up()`: si `prv_documentos` ya existe, el reverso ya corrió.
        if (Schema::hasTable('prv_documentos') || ! Schema::hasTable('ver_documentos')) {
            return;
        }

        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();

            DB::statement("ALTER TABLE `{$p}ver_documentos`
                DROP CONSTRAINT `{$p}ver_documentos_estado_check`,
                DROP CONSTRAINT `{$p}ver_documentos_sujeto_tipo_check`,
                DROP CONSTRAINT `{$p}ver_documentos_tipo_check`,
                DROP CONSTRAINT `{$p}ver_documentos_origen_subida_check`,
                DROP CONSTRAINT `{$p}ver_documentos_pagina_check`");

            DB::statement("ALTER TABLE `{$p}ver_documentos`
                ADD CONSTRAINT `{$p}prv_documentos_estado_check` CHECK (`estado` IN ('en_revision', 'aprobado', 'rechazado', 'vencido', 'anulado', 'archivado')),
                ADD CONSTRAINT `{$p}prv_documentos_sujeto_tipo_check` CHECK (`sujeto_tipo` IN ('proveedor', 'operador', 'auxiliar', 'dron', 'cliente')),
                ADD CONSTRAINT `{$p}prv_documentos_tipo_check` CHECK (`tipo` IN ('selfie', 'cedula_anverso', 'cedula_reverso', 'licencia_conducir', 'habilitacion_dron', 'seguro_responsabilidad', 'registro_dron', 'certificado_fumigacion', 'antecedentes', 'otro', 'documento_identidad')),
                ADD CONSTRAINT `{$p}prv_documentos_origen_subida_check` CHECK (`origen_subida` IN ('usuario', 'oficina')),
                ADD CONSTRAINT `{$p}prv_documentos_pagina_check` CHECK (`pagina` BETWEEN 1 AND 10)");

            DB::statement("ALTER TABLE `{$p}ver_documentos` DROP FOREIGN KEY `{$p}ver_documentos_reemplaza_a_id_foreign`");
            DB::statement("ALTER TABLE `{$p}ver_documentos` ADD CONSTRAINT `{$p}prv_documentos_reemplaza_a_id_foreign` FOREIGN KEY (`reemplaza_a_id`) REFERENCES `{$p}ver_documentos` (`id`) ON DELETE SET NULL");

            DB::statement("ALTER TABLE `{$p}ver_documentos` DROP FOREIGN KEY `{$p}ver_documentos_revisado_por_foreign`");
            DB::statement("ALTER TABLE `{$p}ver_documentos` ADD CONSTRAINT `{$p}prv_documentos_revisado_por_foreign` FOREIGN KEY (`revisado_por`) REFERENCES `{$p}sec_usuarios` (`id`) ON DELETE RESTRICT");

            DB::statement("ALTER TABLE `{$p}ver_documentos` DROP FOREIGN KEY `{$p}ver_documentos_subido_por_foreign`");
            DB::statement("ALTER TABLE `{$p}ver_documentos` ADD CONSTRAINT `{$p}prv_documentos_subido_por_foreign` FOREIGN KEY (`subido_por`) REFERENCES `{$p}sec_usuarios` (`id`) ON DELETE RESTRICT");
        }

        Schema::table('ver_documentos', function (Blueprint $table): void {
            $table->renameIndex('ver_documentos_reemplaza_a_id_index', 'prv_documentos_reemplaza_a_id_index');
            $table->renameIndex('ver_documentos_sujeto_tipo_sujeto_id_tipo_index', 'prv_documentos_sujeto_tipo_sujeto_id_tipo_index');
            $table->renameIndex('ver_documentos_estado_vence_en_index', 'prv_documentos_estado_vence_en_index');
        });

        Schema::rename('ver_documentos', 'prv_documentos');
    }
};
