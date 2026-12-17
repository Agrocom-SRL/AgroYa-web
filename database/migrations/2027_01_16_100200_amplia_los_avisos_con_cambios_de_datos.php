<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los avisos de las solicitudes de cambio de datos personales resueltas (ADR 0088, segundo paso): amplía los CHECK de
 * `ntf_notificaciones` con los tipos `cambio_de_datos_aprobado` y `cambio_de_datos_rechazado` y con el recurso
 * `solicitud_cambio_datos`. Solo MariaDB: en SQLite de las pruebas no hay CHECK.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array TIPOS = ['cambio_de_datos_aprobado', 'cambio_de_datos_rechazado'];

    /** @var list<string> */
    private const array RECURSOS = ['solicitud_cambio_datos'];

    public function up(): void
    {
        $this->reemplazar('tipo', self::TIPOS, []);
        $this->reemplazar('recurso_tipo', self::RECURSOS, []);
    }

    public function down(): void
    {
        // Avisos efímeros, no datos: se borran para poder volver a la lista corta.
        DB::table('ntf_notificaciones')->whereIn('tipo', self::TIPOS)->delete();

        $this->reemplazar('recurso_tipo', [], self::RECURSOS);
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
