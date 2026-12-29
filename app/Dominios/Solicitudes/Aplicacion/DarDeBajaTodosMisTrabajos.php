<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Seguridad\Contratos\CuentaNoVigente;
use App\Dominios\Calificaciones\Contratos\PenalizacionesPorRescision;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;
use App\Dominios\Compartido\Dominio\TextoLibre;
use App\Dominios\Negociacion\Contratos\AlcanceDelIntegrante;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\Excepciones\SolicitudInvalida;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «Dar de baja todos mis trabajos», el pendiente de la pantalla de bloqueo al pedir eliminar la cuenta de un operador (ADR
 * 0047 y 0099 §D): rescinde de una sola vez, con un motivo común, todos los trabajos adjudicados o en ejecución del
 * operador, con causa `baja_de_la_cuenta` (provisional: {@see RescindirSolicitud::porEliminacionDeCuenta}), y republica
 * sola la solicitud del cliente ({@see RepublicarSolicitud}). Todo o nada: una sola transacción con las filas bloqueadas; si
 * un trabajo ya no admite rescisión (cambió de estado entre la vista previa y la confirmación), ninguno se da de baja y la
 * app vuelve a pedir la vista previa. La penalización de cada trabajo queda firme solo si la persona conserva la cuenta, o
 * se descarta si la eliminación se ejecuta (`Calificaciones\Aplicacion\EliminacionDePenalizaciones`).
 */
final class DarDeBajaTodosMisTrabajos
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly PartesDelServicio $partes,
        private readonly PenalizacionesPorRescision $penalizaciones,
        private readonly RescindirSolicitud $rescindir,
        private readonly RepublicarSolicitud $republicar,
        private readonly AlcanceDelIntegrante $alcance,
    ) {}

    /**
     * La consecuencia sumada antes de confirmar: solo lee, no registra nada.
     *
     * @return array{trabajos: int, puntos: int, peso: int, detalle: list<array<string, mixed>>}
     */
    public function vistaPrevia(int $usuarioId): array
    {
        $detalle = [];
        $puntos = 0;
        $peso = 0;

        foreach ($this->trabajosDelOperador($usuarioId) as $solicitud) {
            $datos = $this->partes->datosDeRescision($solicitud, PenalizacionesPorRescision::PROVEEDOR, $usuarioId);
            $consecuencia = $this->penalizaciones->consecuencia($datos, 'baja_de_la_cuenta');

            $detalle[] = ['solicitud_id' => $solicitud->id, ...$consecuencia->aArreglo(false)];
            $puntos += $consecuencia->puntos;
            $peso += $consecuencia->peso;
        }

        return ['trabajos' => count($detalle), 'puntos' => $puntos, 'peso' => $peso, 'detalle' => $detalle];
    }

    /**
     * Ejecuta la baja masiva. Vacío (sin trabajos en curso) no es un error: no hay nada que hacer.
     *
     * @return list<int> los ids de las solicitudes dadas de baja.
     *
     * @throws SolicitudInvalida `motivoRequerido` (422) si el motivo común no alcanza.
     */
    public function ejecutar(int $usuarioId, string $motivo): array
    {
        $motivo = TextoLibre::sanear($motivo);

        if ($motivo === null || mb_strlen($motivo) < RescindirSolicitud::MOTIVO_MIN || mb_strlen($motivo) > RescindirSolicitud::MOTIVO_MAX) {
            throw SolicitudInvalida::motivoRequerido();
        }

        return DB::transaction(function () use ($usuarioId, $motivo): array {
            // Bloquea primero todas las filas, en el mismo orden siempre: todo o nada, sin intercalarse con otra rescisión.
            $ids = $this->trabajosDelOperador($usuarioId)->pluck('id')->all();

            if ($ids === []) {
                return [];
            }

            SolicitudServicio::query()->whereIn('id', $ids)->lockForUpdate()->get();

            foreach ($ids as $solicitudId) {
                $rescindida = $this->rescindir->porEliminacionDeCuenta($usuarioId, $solicitudId, $motivo);

                $this->republicarParaElCliente($rescindida);
            }

            return $ids;
        });
    }

    private function republicarParaElCliente(SolicitudServicio $rescindida): void
    {
        // Un cliente sancionado no vuelve solo al mercado (ADR 0058) y no es una falla. Suspendido o de baja no se copia.
        if (in_array($rescindida->cliente->estado, [EstadoAprobacion::Suspendido, EstadoAprobacion::Baja], true)) {
            return;
        }

        try {
            $this->republicar->ejecutar($rescindida->cliente->usuario_id, $rescindida->id, true);
        } catch (CuentaNoVigente) {
            // La cuenta del cliente está vetada o eliminada: no se republica, y no es una falla.
        } catch (CuentaRestringida) {
            // La copia queda en borrador: se publica al levantarse la restricción.
        } catch (\Throwable $falla) {
            // La republicación automática no debe tumbar la baja masiva ya confirmada (p. ej. el cliente quedó «en espera»,
            // o su terreno ya no existe): queda cancelada y el cliente puede republicar a mano más tarde.
            report($falla);
        }
    }

    /** @return Collection<int, SolicitudServicio> */
    private function trabajosDelOperador(int $usuarioId)
    {
        $proveedor = $this->proveedores->proveedorDeLaCuenta($usuarioId);

        if ($proveedor === null) {
            return collect();
        }

        return SolicitudServicio::query()
            ->with('cliente')
            ->where('proveedor_id', $proveedor->id)
            ->whereIn('estado', [EstadoSolicitud::Adjudicada->value, EstadoSolicitud::EnEjecucion->value])
            ->orderBy('id')
            ->get()
            // Un integrante que no es titular solo da de baja los trabajos que opera él.
            ->filter(fn (SolicitudServicio $solicitud): bool => $this->alcance->leCorresponde($proveedor, $usuarioId, $solicitud->equipo_id, $solicitud->id))
            ->values();
    }
}
