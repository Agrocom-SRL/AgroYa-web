<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El interruptor de las cuentas de revisión de las tiendas (ADR 0097) se guarda en `plt_configuraciones` con
 * `grupo = 'revision'`, pero el CHECK original solo admitía mapas, correo e integraciones. Lo amplía con `revision`.
 * Solo MariaDB: en SQLite de las pruebas no hay CHECK.
 */
return new class extends Migration
{
    private const string GRUPO = 'revision';

    public function up(): void
    {
        $this->reemplazar([self::GRUPO], []);
    }

    public function down(): void
    {
        // El interruptor es configuración, no un dato de negocio: se borra para poder volver a la lista corta.
        DB::table('plt_configuraciones')->where('grupo', self::GRUPO)->delete();

        $this->reemplazar([], [self::GRUPO]);
    }

    /**
     * @param  list<string>  $agregar
     * @param  list<string>  $quitar
     */
    private function reemplazar(array $agregar, array $quitar): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $nombre = "{$p}plt_configuraciones_grupo_check";
        $definicion = (string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', $nombre)
            ->value('CHECK_CLAUSE');
        preg_match_all("/'([a-z_]+)'/", $definicion, $coincidencias);

        $valores = array_values(array_diff(array_unique([...$coincidencias[1], ...$agregar]), $quitar));
        $lista = implode(', ', array_map(static fn (string $valor): string => "'{$valor}'", $valores));

        DB::statement("ALTER TABLE `{$p}plt_configuraciones` DROP CONSTRAINT `{$nombre}`");
        DB::statement("ALTER TABLE `{$p}plt_configuraciones` ADD CONSTRAINT `{$nombre}` CHECK (`grupo` IN ({$lista}))");
    }
};
