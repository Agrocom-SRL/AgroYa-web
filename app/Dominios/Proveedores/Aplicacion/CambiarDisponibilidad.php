<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Dominio\Disponibilidad;
use App\Dominios\Proveedores\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use Illuminate\Support\Carbon;

/**
 * Mueve el interruptor de disponibilidad de una cuenta de proveedor (ADR 0045, punto 8).
 *
 * - La propia cuenta: el titular mueve el de su proveedor; el operador de una empresa, el suyo.
 * - El encargado (titular) marca a un operador de su proveedor. El proveedor ajeno es 404.
 *
 * Gana el último cambio, y la fila guarda cuándo y quién lo hizo (la app del operador muestra
 * «Tu empresa te marcó como ocupado»). Es solo un estado: no emite avisos ni reabre
 * oleadas, así que volver a `disponible` nunca dispara avisos atrasados. El alcance sale de
 * la cuenta autenticada, nunca de un id del request (invariante 5).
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

    /** @throws RegistroInvalido si el operador no es de un proveedor del que la cuenta sea titular. */
    public function deUnOperador(int $titularUsuarioId, int $operadorId, Disponibilidad $valor): Operador
    {
        $proveedor = $this->alcance->proveedorDelTitular($titularUsuarioId);
        $operador = $proveedor === null ? null : Operador::query()->whereKey($operadorId)->where('proveedor_id', $proveedor->id)->first();

        if ($operador === null) {
            throw RegistroInvalido::sujetoAjeno();
        }

        /** @var Operador $cambiado */
        $cambiado = $this->aplicar($operador, $valor, $titularUsuarioId);

        return $cambiado;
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
