<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Negociacion\Aplicacion\FiltrosDeProveedor\SolicitudParaAviso;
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
        private readonly PartesSancionadas $sancionadas,
    ) {}

    /** @return list<int> los que reciben el aviso de entrada: sin los de prioridad baja, en el orden de los anillos */
    public function de(SolicitudParaAviso $solicitud, int $clienteUsuarioId, ?int $proveedorExcluidoId = null): array
    {
        return array_values(array_map(
            static fn (array $c): int => $c['usuario'],
            array_filter($this->ordenados($solicitud, $clienteUsuarioId, $proveedorExcluidoId), static fn (array $c): bool => ! $c['baja']),
        ));
    }

    /**
     * Todos los elegibles en el orden de los anillos (ADR 0099, B): primero los proveedores propios y después los demás, cada
     * grupo por calificación (el promedio solo cuenta con las calificaciones mínimas) y, a igualdad, por cuenta; al final, quienes
     * tienen prioridad baja (`baja`), que solo se avisan cuando ya no queda nadie más.
     *
     * @return list<array{usuario: int, baja: bool}>
     */
    public function ordenados(SolicitudParaAviso $solicitud, int $clienteUsuarioId, ?int $proveedorExcluidoId = null): array
    {
        $minimas = max(0, (int) config('negociacion.oleadas.calificaciones_minimas_para_contar', 3));
        $candidatos = [];

        // Lo de un cliente sancionado no está en el mercado: no se avisa a nadie (ADR 0058).
        if ($this->sancionadas->cliente($clienteUsuarioId)) {
            return [];
        }

        foreach (['propio', 'tercero'] as $grupo) {
            foreach ($this->proveedores->aprobadosDelGrupo($grupo) as $proveedor) {
                // El proveedor que rescindió la solicitud de la que esta es una republicación no recibe el aviso (ADR 0064).
                if ($proveedor->id === $proveedorExcluidoId) {
                    continue;
                }

                // Ni el que tiene un bloqueo vigente con el cliente, lo haya hecho quien lo haya hecho (ADR 0047, punto 18).
                if ($this->bloqueos->hayEntre($clienteUsuarioId, $proveedor->id)) {
                    continue;
                }

                $calificacion = $proveedor->calificacionesConteo >= $minimas ? (float) $proveedor->calificacionPromedio : 0.0;

                // Solo cuentas disponibles (ADR 0045, punto 8): ocupado o en trabajo no recibe aviso, y al volver no hay avisos atrasados.
                foreach ($this->proveedores->usuariosParaAvisoDeNuevasSolicitudes($proveedor->id) as $usuarioId) {
                    // Uno suspendido no recibe avisos de lo que no puede ofertar; sigue viendo la solicitud en el mapa.
                    if ($usuarioId !== $clienteUsuarioId
                        && $this->restricciones->restriccionVigente($usuarioId) === null
                        && $this->preferencias->coincide($usuarioId, $solicitud)) {
                        $candidatos[$usuarioId] ??= [
                            'usuario' => $usuarioId,
                            'baja' => $this->restricciones->tienePrioridadBaja($usuarioId),
                            'propio' => $grupo === 'propio',
                            'calificacion' => $calificacion,
                        ];
                    }
                }
            }
        }

        usort($candidatos, static fn (array $a, array $b): int => [$a['baja'], ! $a['propio'], -$a['calificacion'], $a['usuario']]
            <=> [$b['baja'], ! $b['propio'], -$b['calificacion'], $b['usuario']]);

        return array_map(static fn (array $c): array => ['usuario' => $c['usuario'], 'baja' => $c['baja']], $candidatos);
    }
}
