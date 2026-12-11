<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\CambiarEsperaDeCuenta;
use App\Dominios\Compartido\Dominio\Excepciones\EsperaInvalida;
use App\Dominios\Proveedores\Dominio\TipoSujeto;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Un administrador pone o quita de «en espera» a un operador o al titular de un proveedor (ADR 0066): deja de recibir avisos de solicitudes
 * nuevas, de verlas en el mercado y de ofertar sobre ellas. No es un bloqueo ni una sanción: sus trabajos en curso, el chat, finalizar,
 * calificar y los reclamos siguen. Motivo obligatorio al poner y al quitar; queda en la bitácora y se avisa a la cuenta. Quién puede decidir
 * lo verifica el controlador. El cliente se resuelve en Solicitudes (`CambiarEsperaDeCliente`).
 */
final class CambiarEsperaDeSujeto
{
    public function __construct(private readonly CambiarEsperaDeCuenta $espera, private readonly EstadoDocumentalDeSujeto $documentos) {}

    /** @throws EsperaInvalida */
    public function poner(TipoSujeto $tipo, int $sujetoId, string $motivo, int $actorUsuarioId): void
    {
        $this->cambiar($tipo, $sujetoId, true, $motivo, $actorUsuarioId);
    }

    /** @throws EsperaInvalida */
    public function quitar(TipoSujeto $tipo, int $sujetoId, string $motivo, int $actorUsuarioId): void
    {
        $this->cambiar($tipo, $sujetoId, false, $motivo, $actorUsuarioId);
    }

    private function cambiar(TipoSujeto $tipo, int $sujetoId, bool $poner, string $motivo, int $actorUsuarioId): void
    {
        DB::transaction(function () use ($tipo, $sujetoId, $poner, $motivo, $actorUsuarioId): void {
            $ficha = match ($tipo) {
                TipoSujeto::Operador => Operador::query()->lockForUpdate()->findOrFail($sujetoId),
                TipoSujeto::Proveedor => Proveedor::query()->lockForUpdate()->findOrFail($sujetoId),
                TipoSujeto::Dron, TipoSujeto::Cliente => throw new InvalidArgumentException('Solo el operador y el titular del proveedor se ponen en espera aquí.'),
            };

            $usuarioId = $ficha instanceof Operador ? $ficha->usuario_id : $ficha->usuario_titular_id;

            if ($usuarioId === null) {
                // El proveedor propio de Agrocom no tiene cuenta de app: no hay a quién avisar ni qué poner en espera.
                throw EsperaInvalida::sinCuenta();
            }

            $this->espera->ejecutar(
                $ficha,
                $tipo->value,
                $usuarioId,
                $ficha->estado,
                $this->documentos->sinSubir($tipo->value, $sujetoId) === [],
                $poner,
                $motivo,
                $actorUsuarioId,
            );
        });
    }
}
