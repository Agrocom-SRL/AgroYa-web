<?php

namespace App\Dominios\Calificaciones\Aplicacion;

use App\Dominios\Calificaciones\Contratos\PlazoParaCalificarAlCliente;
use App\Dominios\Calificaciones\Dominio\AutorCalificacion;
use App\Dominios\Calificaciones\Dominio\PlazoDeCalificacion;
use App\Dominios\Calificaciones\Dominio\SujetoCalificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;
use DateTimeImmutable;

/** Implementa {@see PlazoParaCalificarAlCliente} con la misma regla de `EmitirCalificacion::exigirCalificable()`. */
final class ConsultarPlazoParaCalificarAlCliente implements PlazoParaCalificarAlCliente
{
    public function __construct(private readonly ParametrosDeCalificacion $parametros) {}

    public function puedenCalificar(array $calificableDesde): array
    {
        if ($calificableDesde === []) {
            return [];
        }

        $yaCalificadas = Calificacion::query()
            ->whereIn('solicitud_id', array_keys($calificableDesde))
            ->where('autor_rol', AutorCalificacion::Proveedor->value)
            ->where('sujeto_tipo', SujetoCalificacion::Cliente->value)
            ->pluck('solicitud_id')
            ->all();

        $ahora = now()->toDateTimeImmutable();
        $resultado = [];

        foreach ($calificableDesde as $solicitudId => $desde) {
            $resultado[$solicitudId] = $desde !== null
                && ! in_array($solicitudId, $yaCalificadas, true)
                && PlazoDeCalificacion::estaAbierto(new DateTimeImmutable($desde), $ahora, $this->parametros->plazoDias());
        }

        return $resultado;
    }
}
