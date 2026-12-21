<?php

namespace App\Dominios\Verificacion\Aplicacion;

use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Proveedores\Contratos\ReaccionADocumentoDeSujeto;
use App\Dominios\Verificacion\Aplicacion\MaquinaEstados\MaquinaEstadosDocumento;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoPorVencer;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoVencido;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Dominio\VencimientoDocumento;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use DateTimeImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Proceso diario de vencimientos (ADR 0032, punto 4; política de verificación,
 * «Vigencia»): avisa 30 y 7 días antes de que venza un documento aprobado y, al
 * vencer, lo marca `vencido` y suspende al sujeto hasta que cargue uno vigente.
 *
 * Idempotente: correrlo dos veces el mismo día no repite avisos (cada aviso deja
 * su fecha en `aviso_30_en`/`aviso_7_en`), no vuelve a marcar un documento ya
 * vencido ni suspende a quien ya está suspendido. Un documento vencido no
 * suspende si el sujeto tiene otro del mismo tipo aprobado y vigente.
 *
 * Solo recorre tipos que vencen ({@see TipoDocumento::vence()}): la cédula de identidad no vence para ninguna
 * cuenta (ADR 0100, punto 15 y fase F-G) y hoy no hay otro tipo en el catálogo, así que este proceso no tiene
 * nada que recorrer. Un `vence_en` que haya quedado grabado en un documento de identidad de antes de esa
 * decisión no avisa, no vence y no suspende a nadie.
 *
 * Suspender es cosa de la aprobación de cada sujeto, que este módulo no conoce: para el dron lo hace `Flota`, que
 * escucha `DocumentoVencido`; para el proveedor y el operador se pide por el contrato
 * {@see ReaccionADocumentoDeSujeto} (F-A del ADR 0100), que no hace nada para otro `sujetoTipo`.
 */
final class ProcesarVencimientos
{
    public function __construct(
        private readonly ResolverSujeto $sujetos,
        private readonly ReaccionADocumentoDeSujeto $reaccion,
        private readonly MaquinaEstadosDocumento $estados,
    ) {}

    /**
     * @return array{avisos_30: int, avisos_7: int, vencidos: int, suspendidos: int}
     */
    public function ejecutar(?DateTimeImmutable $hoy = null): array
    {
        $hoy ??= new DateTimeImmutable('today');
        $resumen = ['avisos_30' => 0, 'avisos_7' => 0, 'vencidos' => 0, 'suspendidos' => 0];

        $tiposQueVencen = array_map(
            static fn (TipoDocumento $tipo): string => $tipo->value,
            array_filter(TipoDocumento::cases(), static fn (TipoDocumento $tipo): bool => $tipo->vence()),
        );

        Documento::query()
            ->where('estado', EstadoDocumento::Aprobado->value)
            ->whereNotNull('vence_en')
            ->whereIn('tipo', $tiposQueVencen)
            ->orderBy('id')
            ->each(function (Documento $documento) use ($hoy, &$resumen): void {
                $vence = $documento->vence_en->format('Y-m-d');

                match (VencimientoDocumento::clasificar($vence, $hoy)) {
                    VencimientoDocumento::Vencido => $this->vencer($documento, $hoy, $resumen),
                    VencimientoDocumento::PorVencer7 => $this->avisar($documento, $hoy, $vence, corto: true, resumen: $resumen),
                    VencimientoDocumento::PorVencer30 => $this->avisar($documento, $hoy, $vence, corto: false, resumen: $resumen),
                    VencimientoDocumento::Vigente => null,
                };
            });

        return $resumen;
    }

    /** @param  array{avisos_30: int, avisos_7: int, vencidos: int, suspendidos: int}  $resumen */
    private function avisar(Documento $documento, DateTimeImmutable $hoy, string $vence, bool $corto, array &$resumen): void
    {
        $columna = $corto ? 'aviso_7_en' : 'aviso_30_en';

        if ($documento->{$columna} !== null) {
            return;
        }

        $documento->{$columna} = Carbon::instance($hoy);
        $documento->save();

        $sujeto = $this->sujetos->ejecutar($documento->sujeto_tipo, $documento->sujeto_id);

        event(new DocumentoPorVencer(
            $documento->id,
            $documento->sujeto_tipo->value,
            $documento->sujeto_id,
            $documento->tipo->value,
            $vence,
            VencimientoDocumento::diasHasta($vence, $hoy),
            $sujeto->usuariosAAvisar ?? [],
        ));

        $resumen[$corto ? 'avisos_7' : 'avisos_30']++;
    }

    /** @param  array{avisos_30: int, avisos_7: int, vencidos: int, suspendidos: int}  $resumen */
    private function vencer(Documento $documento, DateTimeImmutable $hoy, array &$resumen): void
    {
        DB::transaction(function () use ($documento, $hoy, &$resumen): void {
            $this->estados->vencer($documento);

            $resumen['vencidos']++;

            $sujeto = $this->sujetos->ejecutar($documento->sujeto_tipo, $documento->sujeto_id);

            event(new DocumentoVencido(
                $documento->id,
                $documento->sujeto_tipo->value,
                $documento->sujeto_id,
                $documento->tipo->value,
                $documento->vence_en->format('Y-m-d'),
                $sujeto->usuariosAAvisar ?? [],
            ));

            if ($documento->sujeto_tipo === TipoSujeto::Dron) {
                return;
            }

            $motivo = Texto::de('proveedores.vencimientos.motivo_suspension', [
                'documento' => mb_strtolower(Texto::de('proveedores.documentos.tipo.'.$documento->tipo->value)),
                'fecha' => $documento->vence_en->format('d/m/Y'),
            ]);

            if ($this->reaccion->alVencer($documento->sujeto_tipo->value, $documento->sujeto_id, $documento->tipo->value, $motivo)) {
                $resumen['suspendidos']++;
            }
        });
    }
}
