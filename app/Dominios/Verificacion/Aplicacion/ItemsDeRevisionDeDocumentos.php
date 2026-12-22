<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Infraestructura\Http\ItemDeRevisionDeMedio;
use App\Dominios\Verificacion\Contratos\DatosDocumento;
use App\Dominios\Verificacion\Dominio\RequisitosDocumentales;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;

/**
 * Los documentos de proveedor, operador o dron como ítems de la cuadrícula de revisión del panel. Solo se aprueba
 * o rechaza lo que está «en revisión»; la descarga del original solo viaja si quien mira puede descargar.
 */
final class ItemsDeRevisionDeDocumentos
{
    private const TONO = ['en_revision' => 'warning', 'aprobado' => 'success', 'rechazado' => 'danger', 'vencido' => 'danger', 'anulado' => 'neutral', 'archivado' => 'neutral'];

    /**
     * @param  list<DatosDocumento>  $datos  los de una ficha.
     * @return list<array<string, mixed>>
     */
    public static function deFicha(array $datos, bool $puedeRevisar, bool $puedeDescargar): array
    {
        $ids = array_map(static fn (DatosDocumento $dato): int => $dato->id, $datos);
        $modelos = Documento::query()->whereIn('id', $ids)->get()->keyBy('id');

        $items = [];
        foreach ($modelos->sortBy(fn (Documento $documento): int => (int) array_search($documento->id, $ids, true)) as $documento) {
            $items[] = self::de($documento, $puedeRevisar, $puedeDescargar);
        }

        return $items;
    }

    /**
     * @param  iterable<Documento>  $documentos
     * @param  array<int, string>  $sujetos  nombre del sujeto por id de documento (la cola los mezcla).
     * @return list<array<string, mixed>>
     */
    public static function deModelos(iterable $documentos, bool $puedeRevisar, bool $puedeDescargar, array $sujetos = []): array
    {
        $items = [];
        foreach ($documentos as $documento) {
            $items[] = self::de($documento, $puedeRevisar, $puedeDescargar, $sujetos[$documento->id] ?? null);
        }

        return $items;
    }

    /** @return array<string, mixed> */
    public static function de(Documento $documento, bool $puedeRevisar, bool $puedeDescargar, ?string $sujeto = null): array
    {
        $estado = $documento->estado->value;
        $revisable = $puedeRevisar && $estado === 'en_revision';
        $vigente = $estado === 'en_revision' && $documento->reemplaza_a_id !== null
            ? Documento::query()->find($documento->reemplaza_a_id)
            : null;

        return (new ItemDeRevisionDeMedio(
            clave: 'd'.$documento->id,
            titulo: __('proveedores.documentos.tipo.'.$documento->tipo->value),
            estado: $estado,
            estadoEtiqueta: $vigente === null ? __('proveedores.documentos.estado.'.$estado) : __('proveedores.documentos.reemplazo_pendiente'),
            tono: self::TONO[$estado],
            medio: MedioDeDocumento::de($documento, $puedeDescargar)->aArray(),
            obligatoria: in_array($documento->tipo, app(RequisitosDocumentales::class)->paraSujeto($documento->sujeto_tipo), true),
            pendiente: $estado === 'en_revision',
            puedeAprobar: $revisable,
            puedeRechazar: $revisable,
            urlRevisar: $revisable ? route('panel.verificacion.documentos.revisar', ['documento' => $documento->id], false) : null,
            subtitulo: $sujeto,
            fecha: $documento->created_at->format('d/m/Y'),
            motivo: $documento->motivo_rechazo,
            vigente: $vigente === null ? null : [
                'titulo' => __('proveedores.documentos.version_vigente'),
                'estado_etiqueta' => __('proveedores.documentos.estado.'.$vigente->estado->value),
                'fecha' => $vigente->created_at->format('d/m/Y'),
                'medio' => MedioDeDocumento::de($vigente, $puedeDescargar)->aArray(),
            ],
        ))->aArray();
    }
}
