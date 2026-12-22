<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `ver_documentos_sujeto_tipo_check` deja de admitir `proveedor` (ADR 0101, enmienda del 2026-12-22): toda cuenta de
 * campo es operador. Va después de las migraciones que trasladan los documentos, no en el renombre de la tabla.
 *
 * Si queda algún documento de `proveedor` (un proveedor dado de baja o sin titular no tiene operador que lo reciba),
 * el CHECK lo sigue admitiendo: la fila se conserva (invariante 15) y el despliegue no falla. La aplicación ya no
 * escribe ese valor. Idempotente.
 */
return new class extends Migration
{
    private const array SUJETOS = ['operador', 'auxiliar', 'dron', 'cliente'];

    public function up(): void
    {
        if (! Schema::hasTable('ver_documentos') || DB::table('ver_documentos')->where('sujeto_tipo', 'proveedor')->exists()) {
            return;
        }

        $this->reemplazarCheck(self::SUJETOS);
    }

    public function down(): void
    {
        if (Schema::hasTable('ver_documentos')) {
            $this->reemplazarCheck(['proveedor', ...self::SUJETOS]);
        }
    }

    /** @param  list<string>  $sujetos */
    private function reemplazarCheck(array $sujetos): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $lista = implode(', ', array_map(static fn (string $sujeto): string => "'{$sujeto}'", $sujetos));

        DB::statement("ALTER TABLE `{$p}ver_documentos`
            DROP CONSTRAINT IF EXISTS `{$p}ver_documentos_sujeto_tipo_check`,
            ADD CONSTRAINT `{$p}ver_documentos_sujeto_tipo_check` CHECK (`sujeto_tipo` IN ({$lista}))");
    }
};
