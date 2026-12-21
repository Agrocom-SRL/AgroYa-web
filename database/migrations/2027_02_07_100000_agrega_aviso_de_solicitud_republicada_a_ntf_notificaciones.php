<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR 0047/0099 §D: el aviso al cliente cuando la rescisión por baja de la cuenta del proveedor deja su solicitud
 * republicada (`solicitud_republicada`), distinto del genérico `solicitud_rescindida`. Solo amplía el CHECK de
 * `ntf_notificaciones.tipo` (MariaDB); en SQLite no hay CHECK que ampliar.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const array NUEVOS = ['solicitud_republicada'];

    public function up(): void
    {
        $this->reemplazarCheck(self::NUEVOS, []);
    }

    public function down(): void
    {
        DB::table('ntf_notificaciones')->whereIn('tipo', self::NUEVOS)->delete();

        $this->reemplazarCheck([], self::NUEVOS);
    }

    /**
     * @param  list<string>  $agregar
     * @param  list<string>  $quitar
     */
    private function reemplazarCheck(array $agregar, array $quitar): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        $definicion = (string) DB::table('information_schema.CHECK_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('CONSTRAINT_NAME', "{$p}ntf_notificaciones_tipo_check")
            ->value('CHECK_CLAUSE');
        preg_match_all("/'([a-z_]+)'/", $definicion, $coincidencias);

        $tipos = array_values(array_diff(array_unique([...$coincidencias[1], ...$agregar]), $quitar));
        $lista = implode(', ', array_map(static fn (string $tipo): string => "'{$tipo}'", $tipos));

        DB::statement("ALTER TABLE `{$p}ntf_notificaciones` DROP CONSTRAINT `{$p}ntf_notificaciones_tipo_check`");
        DB::statement("ALTER TABLE `{$p}ntf_notificaciones` ADD CONSTRAINT `{$p}ntf_notificaciones_tipo_check` CHECK (`tipo` IN ({$lista}))");
    }
};
