<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\FichaDeCuentaCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;

/** Implementación Eloquent de {@see FichaDeCuentaCliente}. */
final class FichaDeCuentaClienteEloquent implements FichaDeCuentaCliente
{
    public function propia(int $usuarioId): ?array
    {
        $cliente = Cliente::query()->where('usuario_id', $usuarioId)->first();

        if ($cliente === null) {
            return null;
        }

        return [
            'cliente_id' => $cliente->id,
            'estado' => $cliente->estado->value,
            'motivo_estado' => $cliente->motivo_estado,
            'verificada_por_oficina' => $cliente->verificada_por_oficina_en !== null,
        ];
    }
}
