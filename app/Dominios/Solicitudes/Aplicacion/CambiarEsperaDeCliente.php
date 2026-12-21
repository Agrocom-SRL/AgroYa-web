<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Aplicacion\CambiarEsperaDeCuenta;
use App\Dominios\Compartido\Dominio\Excepciones\EsperaInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Support\Facades\DB;

/**
 * Un administrador pone o quita de «en espera» a un cliente (ADR 0066): deja de poder publicar y republicar solicitudes nuevas hasta que
 * se la quiten. No es un bloqueo ni una sanción automática: sus solicitudes en curso, el chat, finalizar, calificar y los reclamos siguen.
 * Motivo obligatorio al poner y al quitar; queda en la bitácora y se avisa al cliente. Quién puede decidir lo verifica el controlador.
 */
final class CambiarEsperaDeCliente
{
    public function __construct(private readonly CambiarEsperaDeCuenta $espera, private readonly VerificacionDocumental $verificacion) {}

    /** @throws EsperaInvalida */
    public function poner(int $clienteId, string $motivo, int $actorUsuarioId): Cliente
    {
        return $this->cambiar($clienteId, true, $motivo, $actorUsuarioId);
    }

    /** @throws EsperaInvalida */
    public function quitar(int $clienteId, string $motivo, int $actorUsuarioId): Cliente
    {
        return $this->cambiar($clienteId, false, $motivo, $actorUsuarioId);
    }

    private function cambiar(int $clienteId, bool $poner, string $motivo, int $actorUsuarioId): Cliente
    {
        return DB::transaction(function () use ($clienteId, $poner, $motivo, $actorUsuarioId): Cliente {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($clienteId);

            $this->espera->ejecutar(
                $cliente,
                'cliente',
                $cliente->usuario_id,
                $cliente->estado,
                $this->verificacion->sinSubir('cliente', $cliente->id) === [],
                $poner,
                $motivo,
                $actorUsuarioId,
            );

            return $cliente;
        });
    }
}
