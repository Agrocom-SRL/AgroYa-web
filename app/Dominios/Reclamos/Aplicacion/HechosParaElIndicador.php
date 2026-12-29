<?php

namespace App\Dominios\Reclamos\Aplicacion;

use App\Dominios\Indicadores\Contratos\FuenteDeHechos;
use App\Dominios\Indicadores\Contratos\HechoDeRiesgo;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Reclamos\Dominio\EstadoReclamo;
use App\Dominios\Reclamos\Dominio\ParteDeReclamo;
use App\Dominios\Reclamos\Dominio\ResultadoReclamo;
use App\Dominios\Reclamos\Infraestructura\Eloquent\Reclamo;
use DateTimeInterface;

/** Reclamos resueltos en contra de una cuenta, o parcialmente si no los abrió ella (ADR 0111). Vale la última resolución. */
final class HechosParaElIndicador implements FuenteDeHechos
{
    public function hechos(SujetoDelIndicador $sujeto, DateTimeInterface $desde): array
    {
        $esCliente = $sujeto->clienteId !== null;

        if (! $esCliente && $sujeto->proveedorId === null) {
            return [];
        }

        $reclamos = Reclamo::query()->with('resoluciones')
            ->where('estado', EstadoReclamo::Resuelta->value)
            ->where($esCliente ? 'cliente_id' : 'proveedor_id', $esCliente ? $sujeto->clienteId : $sujeto->proveedorId)
            ->get();

        $hechos = [];
        foreach ($reclamos as $reclamo) {
            $resolucion = $reclamo->resoluciones->sortBy('ronda')->last();

            if ($resolucion === null || $resolucion->resuelta_en < $desde) {
                continue;
            }

            $tipo = match (true) {
                $resolucion->resultado === ($esCliente ? ResultadoReclamo::AFavorProveedor : ResultadoReclamo::AFavorCliente) => 'reclamo_en_contra',
                $resolucion->resultado === ResultadoReclamo::Parcial
                    && $reclamo->abierta_por_rol !== ($esCliente ? ParteDeReclamo::Cliente : ParteDeReclamo::Proveedor) => 'reclamo_parcial',
                default => null,
            };

            if ($tipo !== null) {
                $hechos[] = new HechoDeRiesgo(
                    $tipo,
                    $resolucion->resuelta_en,
                    $reclamo->solicitud_id,
                    $esCliente ? "proveedor:{$reclamo->proveedor_id}" : "cliente:{$reclamo->cliente_id}",
                    null,
                    'panel.reclamos.show',
                    $reclamo->id,
                );
            }
        }

        return $hechos;
    }
}
