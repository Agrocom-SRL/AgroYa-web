<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Compartido\Aplicacion\CambiarEsperaDeCuenta;
use App\Dominios\Compartido\Dominio\Excepciones\EsperaInvalida;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Support\Facades\DB;

/**
 * Un administrador pone o quita de «en espera» a un operador o al titular de un proveedor (ADR 0066): deja de recibir avisos de solicitudes
 * nuevas, de verlas en el mercado y de ofertar sobre ellas. No es un bloqueo ni una sanción: sus trabajos en curso, el chat, finalizar,
 * calificar y los reclamos siguen. Motivo obligatorio al poner y al quitar; queda en la bitácora y se avisa a la cuenta. Quién puede decidir
 * lo verifica el controlador. El cliente se resuelve en Solicitudes (`CambiarEsperaDeCliente`).
 */
final class CambiarEsperaDeSujeto
{
    public function __construct(private readonly CambiarEsperaDeCuenta $espera, private readonly VerificacionDocumental $documentos) {}

    /** @throws EsperaInvalida */
    public function poner(TipoSujetoProveedor $tipo, int $sujetoId, string $motivo, int $actorUsuarioId): void
    {
        $this->cambiar($tipo, $sujetoId, true, $motivo, $actorUsuarioId);
    }

    /** @throws EsperaInvalida */
    public function quitar(TipoSujetoProveedor $tipo, int $sujetoId, string $motivo, int $actorUsuarioId): void
    {
        $this->cambiar($tipo, $sujetoId, false, $motivo, $actorUsuarioId);
    }

    private function cambiar(TipoSujetoProveedor $tipo, int $sujetoId, bool $poner, string $motivo, int $actorUsuarioId): void
    {
        DB::transaction(function () use ($tipo, $sujetoId, $poner, $motivo, $actorUsuarioId): void {
            $ficha = match ($tipo) {
                TipoSujetoProveedor::Operador => Operador::query()->lockForUpdate()->findOrFail($sujetoId),
                TipoSujetoProveedor::Proveedor => Proveedor::query()->lockForUpdate()->findOrFail($sujetoId),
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
                // ^ `sinSubir()` es el contrato `VerificacionDocumental`, cuyo método ya era por cadena (igual que hoy): sin cambio de comportamiento.
                $poner,
                $motivo,
                $actorUsuarioId,
            );
        });
    }
}
