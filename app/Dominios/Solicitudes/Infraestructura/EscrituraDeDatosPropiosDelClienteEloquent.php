<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\EscrituraDeDatosPropiosDelCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;

/** Implementación Eloquent de {@see EscrituraDeDatosPropiosDelCliente}. */
final class EscrituraDeDatosPropiosDelClienteEloquent implements EscrituraDeDatosPropiosDelCliente
{
    public function actualizarNombre(int $usuarioId, string $nombre, int $autorId): void
    {
        $cliente = Cliente::query()->where('usuario_id', $usuarioId)->first();

        if ($cliente === null) {
            return;
        }

        $cliente->nombre = mb_substr($nombre, 0, 150);
        $cliente->updated_by = $autorId;
        $cliente->save();
    }
}
