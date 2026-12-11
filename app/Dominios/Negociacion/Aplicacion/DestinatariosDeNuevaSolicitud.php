<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\SolicitudParaAviso;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;

/**
 * A quién le toca el aviso de «nueva solicitud» de una solicitud con estos datos: cada cuenta de proveedor aprobada y disponible
 * cuyos filtros la dejan pasar (`negociacion-contrato.md` §7, ADR 0045 y 0058). Lo usan el aviso al abrirse una solicitud y el de
 * una edición que hace que ahora coincida con un operador al que antes no le llegaba (ADR 0065).
 */
final class DestinatariosDeNuevaSolicitud
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly PreferenciasDeAviso $preferencias,
        private readonly RestriccionesDeCuenta $restricciones,
        private readonly Bloqueos $bloqueos,
    ) {}

    /** @return list<int> */
    public function de(SolicitudParaAviso $solicitud, int $clienteUsuarioId, ?int $proveedorExcluidoId = null): array
    {
        $usuarios = [];

        /** @var list<DatosProveedor> $aprobados */
        $aprobados = [...$this->proveedores->aprobadosDelGrupo('propio'), ...$this->proveedores->aprobadosDelGrupo('tercero')];

        foreach ($aprobados as $proveedor) {
            // El proveedor que rescindió la solicitud de la que esta es una republicación no recibe el aviso (ADR 0064).
            if ($proveedor->id === $proveedorExcluidoId) {
                continue;
            }

            // Ni el que tiene un bloqueo vigente con el cliente, lo haya hecho quien lo haya hecho (ADR 0047, punto 18).
            if ($this->bloqueos->hayEntre($clienteUsuarioId, $proveedor->id)) {
                continue;
            }

            // Solo cuentas disponibles (ADR 0045, punto 8): ocupado o en trabajo no recibe aviso, y al volver no hay avisos atrasados.
            foreach ($this->proveedores->usuariosParaAvisoDeNuevasSolicitudes($proveedor->id) as $usuarioId) {
                // Un operador con 3 o más puntos de reincidencia queda fuera de la primera oleada (ADR 0058, punto 7) y uno suspendido
                // no recibe avisos de lo que no puede ofertar; ambos siguen viendo la solicitud en el mapa.
                if ($usuarioId !== $clienteUsuarioId
                    && ! $this->restricciones->tienePrioridadBaja($usuarioId)
                    && $this->restricciones->restriccionVigente($usuarioId) === null
                    && $this->preferencias->coincide($usuarioId, $solicitud)) {
                    $usuarios[] = $usuarioId;
                }
            }
        }

        return $usuarios;
    }
}
