<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La acción `leido` de la bitácora: cada lectura del chat de un servicio por el personal (ADR 0047, enmienda del
 * 2026-12-09). Solo amplía el CHECK de `plt_bitacoras.accion` (MariaDB); en SQLite no hay CHECK que ampliar. Al revertir,
 * las lecturas ya registradas no se borran: pasan a `descargado` (la otra acción de acceso sin cambio) y conservan su
 * detalle, para que la constancia de quién leyó qué no se pierda.
 */
return new class extends Migration
{
    private const array CON_LEIDO = ['creado', 'actualizado', 'eliminado', 'descargado', 'leido'];

    private const array SIN_LEIDO = ['creado', 'actualizado', 'eliminado', 'descargado'];

    public function up(): void
    {
        $this->reemplazarCheck(self::CON_LEIDO);
    }

    public function down(): void
    {
        DB::table('plt_bitacoras')->where('accion', 'leido')->update(['accion' => 'descargado']);

        $this->reemplazarCheck(self::SIN_LEIDO);
    }

    /** @param  list<string>  $acciones */
    private function reemplazarCheck(array $acciones): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $lista = implode(', ', array_map(static fn (string $accion): string => "'{$accion}'", $acciones));

        DB::statement("ALTER TABLE `{$p}plt_bitacoras` DROP CONSTRAINT `{$p}plt_bitacoras_accion_check`");
        DB::statement("ALTER TABLE `{$p}plt_bitacoras` ADD CONSTRAINT `{$p}plt_bitacoras_accion_check` CHECK (`accion` IN ({$lista}))");
    }
};
