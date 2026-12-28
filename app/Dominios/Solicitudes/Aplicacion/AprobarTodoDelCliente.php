<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Aplicacion\Bitacora\RegistrarEventoDeBitacora;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\AccionBitacora;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionTotalImposible;
use App\Dominios\Compartido\Dominio\ResumenDeAprobacionTotal;
use App\Dominios\Compartido\Dominio\TransicionesAprobacion;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use Illuminate\Support\Facades\DB;

/**
 * «Aprobar todo» de un cliente (ADR 0103): sus documentos y su cuenta, también lo rechazado, en una transacción. Que falten documentos
 * no lo impide: queda «verificada por la oficina». No rehabilita una cuenta suspendida ni dada de baja.
 */
final class AprobarTodoDelCliente
{
    public function __construct(
        private readonly CambiarEstadoDeCliente $cambiar,
        private readonly VerificacionDocumental $documentos,
        private readonly RegistrarEventoDeBitacora $bitacora,
    ) {}

    public function resumen(Cliente $cliente): ResumenDeAprobacionTotal
    {
        if (! $this->admite($cliente->estado)) {
            return new ResumenDeAprobacionTotal(disponible: false);
        }

        $rechazado = static fn (string $nombre): string => Texto::de('aprobacion.total.rechazado', ['nombre' => $nombre]);
        $cuenta = Texto::de('aprobacion.total.cuenta');
        $porAprobar = match ($cliente->estado) {
            EstadoAprobacion::Aprobado => [],
            EstadoAprobacion::Rechazado => [$rechazado($cuenta)],
            default => [$cuenta],
        };
        $faltan = [];

        foreach ($this->documentos->enRevision('cliente', $cliente->id) as $tipo) {
            $porAprobar[] = Texto::de('proveedores.documentos.tipo.'.$tipo);
        }

        foreach ($this->documentos->requisitosDe('cliente', $cliente->id) as $requisito) {
            $nombre = Texto::de('proveedores.documentos.tipo.'.$requisito['codigo']);

            if ($requisito['estado'] === 'rechazado') {
                $porAprobar[] = $rechazado($nombre);
            } elseif ($requisito['estado'] === 'sin_subir') {
                $faltan[] = $nombre;
            }
        }

        return new ResumenDeAprobacionTotal($porAprobar !== [], $porAprobar, $faltan);
    }

    /**
     * @param  string|null  $motivo  opcional; queda en el historial, no lo ve el cliente.
     * @param  string|null  $huella  la del resumen que vio el administrador; si ya es otro, no se aprueba nada.
     * @return bool `false` si no quedaba nada por aprobar.
     *
     * @throws AprobacionTotalImposible si la cuenta no lo admite.
     */
    public function ejecutar(int $clienteId, int $actorUsuarioId, ?string $motivo = null, ?string $huella = null): bool
    {
        $motivo = trim((string) $motivo);

        return DB::transaction(function () use ($clienteId, $actorUsuarioId, $motivo, $huella): bool {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($clienteId);

            if (! $this->admite($cliente->estado)) {
                throw AprobacionTotalImposible::por(Texto::de('aprobacion.total.errores.estado', ['estado' => mb_strtolower(Texto::de('aprobacion.estado.'.$cliente->estado->value))]));
            }

            $resumen = $this->resumen($cliente);

            if (! $resumen->disponible) {
                return false;
            }

            if ($huella !== null && $huella !== $resumen->huella()) {
                throw AprobacionTotalImposible::cambio();
            }

            $this->documentos->aprobarEnRevision('cliente', $cliente->id, $actorUsuarioId);
            $this->documentos->aprobarRechazados('cliente', $cliente->id, $actorUsuarioId);

            if ($cliente->estado !== EstadoAprobacion::Aprobado) {
                $this->cambiar->aprobar($cliente->id, $actorUsuarioId, $motivo, aprobacionTotal: true);
            } else {
                event(new EstadoDeCuentaCambio($cliente->usuario_id, EstadoDeCuentaCambio::APROBACION, $cliente->estado->value, $cliente->en_espera_desde !== null, $this->documentos->sinSubir('cliente', $cliente->id) === []));
            }

            $this->bitacora->ejecutar($actorUsuarioId, 'sol_clientes', $cliente->id, AccionBitacora::Actualizado, [
                'evento' => 'aprobacion_total',
                'motivo' => $motivo ?: null,
                'detalle' => implode(', ', $resumen->porAprobar),
                'faltaba' => implode(', ', $resumen->faltan) ?: null,
                'cuenta_registrada_por_quien_aprueba' => $cliente->created_by === $actorUsuarioId ? 1 : 0,
            ]);

            return true;
        });
    }

    private function admite(EstadoAprobacion $estado): bool
    {
        return $estado === EstadoAprobacion::Aprobado || TransicionesAprobacion::aprobableEnTotal($estado);
    }
}
