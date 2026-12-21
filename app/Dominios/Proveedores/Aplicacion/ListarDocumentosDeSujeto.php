<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Contratos\DatosDocumento;
use App\Dominios\Proveedores\Contratos\LecturaDocumentos;
use App\Dominios\Proveedores\Dominio\EstadoDocumento;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Dominio\VencimientoDocumento;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Documento;
use DateTimeImmutable;

/**
 * Documentos de un sujeto, con los días que faltan para vencer ya calculados: la vista no calcula nada. Incluye
 * los de sus sujetos equivalentes (la persona de un proveedor independiente es también su operador, ver
 * {@see SujetosEquivalentes}): la ficha los tiene que mostrar sin importar bajo cuál de los dos quedaron.
 */
final class ListarDocumentosDeSujeto implements LecturaDocumentos
{
    public function __construct(private readonly SujetosEquivalentes $equivalentes = new SujetosEquivalentes) {}

    public function de(string $sujetoTipo, int $sujetoId): array
    {
        $hoy = new DateTimeImmutable('today');
        $pares = $this->equivalentes->de(TipoSujeto::from($sujetoTipo), $sujetoId);

        return Documento::query()
            ->where(function ($consulta) use ($pares): void {
                foreach ($pares as $par) {
                    $consulta->orWhere(function ($interna) use ($par): void {
                        $interna->where('sujeto_tipo', $par['tipo']->value)->where('sujeto_id', $par['id']);
                    });
                }
            })
            // La historia (anulado, archivado) no se lista como documento del sujeto (ADR 0073).
            ->whereNotIn('estado', [EstadoDocumento::Anulado->value, EstadoDocumento::Archivado->value])
            ->orderByDesc('id')
            ->get()
            ->map(static function (Documento $documento) use ($hoy): DatosDocumento {
                $vence = $documento->vence_en?->format('Y-m-d');

                return new DatosDocumento(
                    $documento->id,
                    $documento->tipo->value,
                    $documento->estado->value,
                    $documento->vence_en?->format('d/m/Y'),
                    $vence === null ? null : VencimientoDocumento::diasHasta($vence, $hoy),
                    $documento->motivo_rechazo,
                    $documento->nombre_original,
                    $documento->bytes,
                    $documento->created_at->format('d/m/Y'),
                    $documento->created_at->toIso8601String(),
                );
            })
            ->all();
    }
}
