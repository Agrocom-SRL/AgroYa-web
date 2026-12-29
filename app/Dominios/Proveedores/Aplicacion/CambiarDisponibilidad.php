<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use Illuminate\Support\Carbon;

/**
 * Mueve el interruptor de disponibilidad de la propia cuenta (ADR 0045, punto 8): el titular mueve el de su proveedor; el
 * operador vinculado a una empresa anterior, el suyo. Nadie marca la de otra cuenta (ADR 0117).
 *
 * La fila guarda cuándo y quién lo hizo. Es solo un estado: no emite avisos ni reabre oleadas, así que volver a
 * `disponible` nunca dispara avisos atrasados. El alcance sale de la cuenta autenticada, nunca de un id del request
 * (invariante 5).
 */
final class CambiarDisponibilidad
{
    public function __construct(private readonly AlcanceDelSolicitante $alcance) {}

    /** @return Proveedor|Operador|null la fila cambiada, o null si la cuenta no es titular ni operador de un proveedor. */
    public function propia(int $usuarioId, Disponibilidad $valor): Proveedor|Operador|null
    {
        $registro = $this->alcance->proveedorDelTitular($usuarioId) ?? $this->alcance->operadorDeLaCuenta($usuarioId);

        return $registro === null ? null : $this->aplicar($registro, $valor, $usuarioId);
    }

    private function aplicar(Proveedor|Operador $registro, Disponibilidad $valor, int $autorId): Proveedor|Operador
    {
        $registro->update([
            'disponibilidad' => $valor,
            'disponibilidad_cambiada_en' => Carbon::now(),
            'disponibilidad_cambiada_por' => $autorId,
        ]);

        return $registro;
    }
}
