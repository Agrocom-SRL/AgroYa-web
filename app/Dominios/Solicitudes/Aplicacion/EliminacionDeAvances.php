<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RedactarBitacora;
use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Solicitudes\Contratos\RetencionDeAvances;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * El borrado definitivo de las fotos de avance (ADR 0104), con los archivos del disco y sus derivados: al ejecutar la
 * eliminación de la cuenta que las subió, y al vencer la retención del servicio. Va por consulta directa (excepción del
 * invariante 8, ADR 0047) y redacta lo que copió la bitácora. Que un trabajo en curso impida eliminar la cuenta ya lo
 * dicen Negociación (operador) y {@see EliminacionDeCliente} (cliente).
 */
final class EliminacionDeAvances implements ParticipanteDeEliminacion, RetencionDeAvances
{
    private const string TABLA = 'sol_solicitud_avances';

    public function __construct(
        private readonly AlmacenDeMedios $almacen,
        private readonly RedactarBitacora $bitacora,
    ) {}

    public function impedimentos(int $usuarioId): array
    {
        return [];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $this->borrar(DB::table(self::TABLA)->where('autor_usuario_id', $usuarioId));
    }

    public function solicitudesConAvances(): array
    {
        return array_map(intval(...), array_values(DB::table(self::TABLA)->distinct()->pluck('solicitud_id')->all()));
    }

    public function purgar(int $solicitudId): int
    {
        return $this->borrar(DB::table(self::TABLA)->where('solicitud_id', $solicitudId));
    }

    private function borrar(Builder $consulta): int
    {
        $filas = $consulta->get(['id', 'archivo', 'deleted_at']);
        $ids = array_map(intval(...), array_values($filas->pluck('id')->all()));

        foreach ($filas as $fila) {
            $this->almacen->borrar($fila->archivo);
        }

        DB::table(self::TABLA)->whereIn('id', $ids)->delete();
        $this->bitacora->registros(self::TABLA, $ids);

        return $filas->whereNull('deleted_at')->count();
    }
}
