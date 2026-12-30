<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Indicadores\Contratos\FuenteDeHechos;
use App\Dominios\Indicadores\Contratos\HechoDeRiesgo;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Negociacion\Dominio\EstadoDeReporte;
use App\Dominios\Negociacion\Dominio\ResolucionDeReporte;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use DateTimeInterface;

/** Reportes del chat confirmados contra una cuenta (ADR 0111): los abiertos y los «sin lugar» no cuentan. */
final class HechosParaElIndicador implements FuenteDeHechos
{
    public function hechos(SujetoDelIndicador $sujeto, DateTimeInterface $desde): array
    {
        return array_values(Reporte::query()
            ->where('reportado_usuario_id', $sujeto->usuarioId)
            ->where('estado', EstadoDeReporte::Resuelto->value)
            ->where('resolucion', '!=', ResolucionDeReporte::SinLugar->value)
            ->where('resuelto_en', '>=', $desde)
            ->get()
            ->map(fn (Reporte $r): HechoDeRiesgo => new HechoDeRiesgo(
                'reporte_confirmado',
                $r->resuelto_en ?? $desde,
                $r->solicitud_id,
                "usuario:{$r->reportante_usuario_id}",
                null,
                'panel.reportes-chat.show',
                $r->id,
            ))
            ->all());
    }
}
