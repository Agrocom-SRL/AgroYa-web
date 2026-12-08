<?php

namespace App\Dominios\Calificaciones\Aplicacion\MaquinaEstados;

use App\Dominios\Calificaciones\Dominio\TransicionesPenalizacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Penalizacion;

/**
 * Única clase que escribe el `estado` de una penalización (invariante 7 de CLAUDE.md, ADR 0058). La fila nace `firme` o
 * `provisional` y no cambia después: una resolución del administrador es un registro propio
 * ({@see TransicionesPenalizacion}), no una edición de esta fila.
 */
final class MaquinaEstadosPenalizacion
{
    /**
     * @param  array<string, mixed>  $atributos  sin `estado`: lo fija esta clase.
     */
    public function crear(array $atributos, string $estadoInicial): Penalizacion
    {
        if (! TransicionesPenalizacion::esInicial($estadoInicial)) {
            throw new \InvalidArgumentException("Una penalización no nace {$estadoInicial}.");
        }

        $penalizacion = new Penalizacion($atributos);
        $penalizacion->estado = $estadoInicial;
        $penalizacion->save();

        return $penalizacion;
    }

    /** ¿Se puede resolver esta penalización? Solo una `provisional`. */
    public function admiteResolucion(Penalizacion $penalizacion): bool
    {
        return TransicionesPenalizacion::admiteResolucion((string) $penalizacion->estado);
    }
}
