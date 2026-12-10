<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\LecturaDeFichaDeCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;

/** Implementación Eloquent de {@see LecturaDeFichaDeCliente}. */
final class LecturaDeFichaDeClienteEloquent implements LecturaDeFichaDeCliente
{
    public function de(int $clienteId): ?array
    {
        $cliente = Cliente::query()->find($clienteId);

        return $cliente === null ? null : [
            'nombre' => $cliente->razon_social,
            'usuario_id' => $cliente->usuario_id,
            'estado' => $cliente->estado->value,
            'en_espera' => $cliente->en_espera_desde !== null,
        ];
    }
}
