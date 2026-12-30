<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\LecturaParaPreferentes;
use App\Dominios\Solicitudes\Dominio\LimpiezaTerreno;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use DateTimeInterface;

final class LecturaParaPreferentesEloquent implements LecturaParaPreferentes
{
    public function limpiezas(): array
    {
        return LimpiezaTerreno::valores();
    }

    public function publicadasDesde(DateTimeInterface $desde): iterable
    {
        $consulta = SolicitudServicio::query()
            ->select(['id', 'hectareas_solicitadas', 'limpieza', 'cultivo', 'provincia_codigo'])
            ->where('publicada_en', '>=', $desde)
            ->where('urgente', false);

        foreach ($consulta->lazyById() as $solicitud) {
            yield [
                'hectareas' => $solicitud->hectareas_solicitadas === null ? null : (string) $solicitud->hectareas_solicitadas,
                'limpieza' => $solicitud->limpieza?->value,
                'cultivo' => $solicitud->cultivo,
                'provincia' => $solicitud->provincia_codigo,
            ];
        }
    }
}
