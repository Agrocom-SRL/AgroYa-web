<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Flota\Contratos\EquiposDeOfertas;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Negociacion\Contratos\TrabajoEnMarcha;
use App\Dominios\Negociacion\Dominio\ReglaDeUnTrabajo;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;
use Illuminate\Support\Carbon;

/**
 * Un trabajo a la vez (ADR 0118). La regla es de la persona que opera, con todos sus equipos y drones: sus trabajos en marcha
 * son las solicitudes `adjudicada` o `en_ejecucion` de cualquiera de ellos.
 */
final class UnTrabajoALaVez implements TrabajoEnMarcha
{
    public function __construct(
        private readonly PasosDeSolicitud $solicitudes,
        private readonly LecturaProveedores $proveedores,
        private readonly LecturaIntegrantesDeEquipo $integrantes,
        private readonly EquiposDeOfertas $equipos,
    ) {}

    public function operadorDelEquipo(?int $equipoId): ?int
    {
        return $equipoId === null ? null : $this->integrantes->integrantes($equipoId)?->operadorId;
    }

    /** La cuenta de quien opera el equipo: es la que se bloquea para decidir de a uno (ADR 0118). */
    public function cuentaDelEquipo(?int $equipoId): ?int
    {
        $operadorId = $this->operadorDelEquipo($equipoId);

        return $operadorId === null ? null : $this->proveedores->operador($operadorId)?->usuarioId;
    }

    /**
     * Los equipos, también los ya cerrados, de la persona que opera.
     *
     * @return list<int>
     */
    public function equiposDelOperador(int $operadorId): array
    {
        $usuarioId = $this->proveedores->operador($operadorId)?->usuarioId;
        $suyos = $usuarioId === null ? [] : $this->proveedores->registrosDeCuenta($usuarioId)['operadores'];

        return $this->equipos->delOperador(array_values(array_unique([$operadorId, ...$suyos])));
    }

    public function admite(?int $operadorId, ?string $ventanaHasta, int $exceptoSolicitudId): bool
    {
        return $operadorId === null
            || ReglaDeUnTrabajo::admite($this->inicios($this->equiposDelOperador($operadorId), $exceptoSolicitudId), $ventanaHasta);
    }

    /** Lo mismo para una cuenta: la que no opera equipos no tiene trabajo que la limite. */
    public function cuentaAdmite(int $usuarioId, ?string $ventanaHasta, int $exceptoSolicitudId): bool
    {
        return ReglaDeUnTrabajo::admite($this->inicios($this->equiposDeLaCuenta($usuarioId), $exceptoSolicitudId), $ventanaHasta);
    }

    /** Para los avisos de solicitudes nuevas: no salen a quien no podría tomarla. */
    public function cuentaAdmiteSolicitud(int $usuarioId, int $solicitudId): bool
    {
        return $this->cuentaAdmite($usuarioId, $this->solicitudes->datos($solicitudId)?->ventanaHasta, $solicitudId);
    }

    public function de(int $usuarioId): ?array
    {
        $trabajos = $this->solicitudes->trabajosEnMarcha($this->equiposDeLaCuenta($usuarioId));

        if ($trabajos === []) {
            return null;
        }

        // El que no tiene fecha manda (no deja tomar ninguno); si no, el de inicio más próximo.
        usort($trabajos, static fn (array $a, array $b): int => [$a['inicio'] !== null, $a['inicio'], $a['solicitud_id']]
            <=> [$b['inicio'] !== null, $b['inicio'], $b['solicitud_id']]);

        return [
            'solicitud_id' => $trabajos[0]['solicitud_id'],
            'inicio' => $trabajos[0]['inicio'],
            'puede_ofertar_hasta' => ReglaDeUnTrabajo::puedeOfertarHasta(array_column($trabajos, 'inicio'), Carbon::today()->toDateString()),
        ];
    }

    /** @return list<int> */
    private function equiposDeLaCuenta(int $usuarioId): array
    {
        $operadores = $this->proveedores->registrosDeCuenta($usuarioId)['operadores'];

        return $operadores === [] ? [] : $this->equipos->delOperador($operadores);
    }

    /**
     * @param  list<int>  $equipoIds
     * @return list<string|null>
     */
    private function inicios(array $equipoIds, int $exceptoSolicitudId): array
    {
        $trabajos = array_filter(
            $this->solicitudes->trabajosEnMarcha($equipoIds),
            static fn (array $trabajo): bool => $trabajo['solicitud_id'] !== $exceptoSolicitudId,
        );

        return array_values(array_column($trabajos, 'inicio'));
    }
}
