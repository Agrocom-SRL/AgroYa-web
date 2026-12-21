<?php

namespace App\Dominios\Reclamos\Aplicacion;

use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Reclamos\Dominio\EstadoReclamo;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use Illuminate\Support\Facades\DB;

/**
 * Lo que Reclamos aporta a la eliminación de una cuenta (ADR 0047, puntos 3 y 6; ADR 0099 §D): un reclamo abierto o en
 * revisión la impide hasta que se resuelva. Si la persona lo abrió, el motivo es `reclamo_propio_abierto` y la salida es
 * retirarlo (`POST /api/reclamos/{id}/retirar`, ya existente); si lo abrió la contraparte, es `reclamo_de_contraparte_abierto`
 * y solo queda esperar su resolución. Al ejecutarla se borra el texto que escribió la persona (el detalle de los
 * reclamos que abrió y sus mensajes); el reclamo, su motivo, el monto y la resolución se conservan como registro del
 * resultado, hasta la purga del texto de la contraparte a los 12 meses del cierre del servicio (punto 9).
 */
final class EliminacionDeReclamos implements ParticipanteDeEliminacion
{
    public function __construct(private readonly LecturaProveedores $proveedores) {}

    public function impedimentos(int $usuarioId): array
    {
        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        $vivos = DB::table('rcl_reclamos')
            ->whereNull('deleted_at')
            ->whereIn('estado', [EstadoReclamo::Abierta->value, EstadoReclamo::EnRevision->value])
            ->where(static function ($consulta) use ($usuarioId, $proveedor): void {
                $consulta->where('abierta_por_usuario_id', $usuarioId)->orWhere('cliente_usuario_id', $usuarioId);

                if ($proveedor !== null) {
                    $consulta->orWhere('proveedor_id', $proveedor->id);
                }
            })
            ->get(['abierta_por_usuario_id']);

        if ($vivos->isEmpty()) {
            return [];
        }

        return $vivos->contains('abierta_por_usuario_id', $usuarioId)
            ? ['reclamo_propio_abierto']
            : ['reclamo_de_contraparte_abierto'];
    }

    public function alSolicitar(int $usuarioId): void {}

    public function anonimizar(int $usuarioId): void
    {
        $borrado = __('seguridad.eliminacion.mensaje_borrado');

        // Por consulta directa y sin tocar `updated_at`: la fecha de cierre del reclamo cuenta para la retención del servicio.
        DB::table('rcl_reclamos')->where('abierta_por_usuario_id', $usuarioId)->update(['detalle' => $borrado]);
        DB::table('rcl_mensajes')->where('autor_usuario_id', $usuarioId)->update(['texto' => $borrado]);
    }
}
