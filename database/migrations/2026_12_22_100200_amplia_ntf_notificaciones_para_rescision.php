<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Amplía el catálogo cerrado de tipos de `ntf_notificaciones` con el aviso a la
 * contraparte de que el servicio fue rescindido (ADR 0052). Solo cambia la restricción
 * CHECK (solo PostgreSQL) y parte de la lista vigente que lee de la propia restricción,
 * para no repetir nombres que otra migración ya renombró: no toca filas.
 */
return new class extends Migration
{
    private const TIPO_NUEVO = 'solicitud_rescindida';

    private const RESTRICCION = 'ntf_notificaciones_tipo_chk';

    public function up(): void
    {
        $this->reemplazar(fn (array $tipos): array => [...array_diff($tipos, [self::TIPO_NUEVO]), self::TIPO_NUEVO]);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql' && DB::table('ntf_notificaciones')->where('tipo', self::TIPO_NUEVO)->exists()) {
            throw new RuntimeException('Hay avisos de rescisión en ntf_notificaciones: retíralos antes de revertir esta migración.');
        }

        $this->reemplazar(fn (array $tipos): array => array_values(array_diff($tipos, [self::TIPO_NUEVO])));
    }

    /** @param  callable(list<string>): list<string>  $cambiar */
    private function reemplazar(callable $cambiar): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $prefijo = DB::getTablePrefix();
        $nombre = $prefijo.self::RESTRICCION;
        $fila = DB::selectOne(
            'SELECT pg_get_constraintdef(c.oid) AS definicion FROM pg_constraint c JOIN pg_class t ON t.oid = c.conrelid WHERE t.relname = ? AND c.conname = ?',
            [$prefijo.'ntf_notificaciones', $nombre],
        );

        if ($fila === null) {
            return;
        }

        preg_match_all("/'([^']*)'::character varying/", $fila->definicion, $coincidencias);

        $lista = implode(', ', array_map(static fn (string $t): string => "'{$t}'", $cambiar($coincidencias[1])));

        DB::statement("ALTER TABLE {$prefijo}ntf_notificaciones DROP CONSTRAINT {$nombre}");
        DB::statement("ALTER TABLE {$prefijo}ntf_notificaciones ADD CONSTRAINT {$nombre} CHECK (tipo IN ({$lista}))");
    }
};
