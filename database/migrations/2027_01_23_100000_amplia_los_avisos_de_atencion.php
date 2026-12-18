<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los avisos de atención: amplía el CHECK de
 * `ntf_notificaciones.tipo` con `reclamo_respondido` (soporte escribió en un reclamo) y `reporte_revisado` (soporte resolvió
 * un reporte del chat). Solo MariaDB: en SQLite de las pruebas no hay CHECK.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array TIPOS = ['reclamo_respondido', 'reporte_revisado'];

    public function up(): void
    {
        $this->reemplazar('tipo', self::TIPOS, []);
    }

    public function down(): void
    {
        // Avisos efímeros, no datos: se borran para poder volver a la lista corta.
        DB::table('ntf_notificaciones')->whereIn('tipo', self::TIPOS)->delete();

        $this->reemplazar('tipo', [], self::TIPOS);
    }

    /**
     * @param  list<string>  $agregar
     * @param  list<string>  $quitar
     */
    private function reemplazar(string $columna, array $agregar, array $quitar): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $nombre = "{$p}ntf_notificaciones_{$columna}_check";
        $definicion = (string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', $nombre)
            ->value('CHECK_CLAUSE');
        preg_match_all("/'([a-z_]+)'/", $definicion, $coincidencias);

        $valores = array_values(array_diff(array_unique([...$coincidencias[1], ...$agregar]), $quitar));
        $lista = implode(', ', array_map(static fn (string $valor): string => "'{$valor}'", $valores));

        DB::statement("ALTER TABLE `{$p}ntf_notificaciones` DROP CONSTRAINT `{$nombre}`");
        DB::statement("ALTER TABLE `{$p}ntf_notificaciones` ADD CONSTRAINT `{$nombre}` CHECK (`{$columna}` IN ({$lista}))");
    }
};
