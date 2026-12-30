<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Flota\Contratos\DronDeOferta;
use App\Dominios\Flota\Contratos\DronNoElegible;
use App\Dominios\Flota\Dominio\Excepciones\DronPrincipalInvalido;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El dron principal de un operador (ADR 0105): el de su equipo vigente, si está aprobado. No se guarda aparte: es el
 * dron con el que oferta y el que ve el cliente, y un operador tiene un solo equipo vigente.
 */
final class DronPrincipal implements DronDeOferta
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly GarantizaEquipoDeIndependiente $equipos,
        private readonly DronesDelOperador $drones,
    ) {}

    public function delOperador(int $operadorId): ?int
    {
        $hoy = Carbon::today();
        $dronId = Equipo::query()
            ->where('operador_id', $operadorId)
            ->whereDate('vigente_desde', '<=', $hoy)
            ->where(static fn (Builder $vigencia) => $vigencia->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', $hoy))
            ->whereHas('dron', static fn (Builder $dron) => $dron->where('estado', EstadoAprobacion::Aprobado->value))
            ->orderByDesc('id')
            ->value('dron_id');

        return $dronId === null ? null : (int) $dronId;
    }

    /** El principal de la cuenta titular: el de su propia ficha de operador o, si no vuela, el del único operador que tiene. */
    public function delTitular(int $proveedorId): ?int
    {
        $proveedor = $this->proveedores->proveedor($proveedorId);
        $operador = $proveedor === null ? null : $this->operadorDelTitular($proveedor);

        return $operador === null ? null : $this->delOperador($operador->id);
    }

    /**
     * Idempotente: marcar el que ya es principal no cambia nada. Las ofertas y los trabajos conservan el equipo, y por lo
     * tanto el dron, con el que nacieron.
     *
     * @throws OperacionDeFlotaInvalida si la cuenta no es titular o el dron no es suyo.
     * @throws DronPrincipalInvalido
     */
    public function marcar(int $actorUsuarioId, int $dronId): Dron
    {
        $proveedor = $this->proveedores->proveedorDelTitular($actorUsuarioId) ?? throw OperacionDeFlotaInvalida::sinProveedor();

        return $this->usar($proveedor, $this->operadorDelTitular($proveedor), true, $actorUsuarioId, $dronId);
    }

    public function equipoConDron(int $usuarioId, int $proveedorId, int $dronId): int
    {
        $proveedor = $this->proveedores->proveedor($proveedorId);
        $esTitular = $proveedor !== null && $proveedor->usuarioTitularId === $usuarioId;
        $operador = null;

        foreach ($proveedor === null ? [] : $this->proveedores->operadoresDe($proveedorId) as $candidato) {
            if ($candidato->usuarioId === $usuarioId) {
                $operador = $candidato;

                break;
            }
        }

        if ($operador === null && $esTitular) {
            $operador = $this->operadorDelTitular($proveedor);
        }

        if ($proveedor === null || ($operador === null && ! $esTitular)) {
            throw new DronNoElegible(OperacionDeFlotaInvalida::dronAjeno()->getMessage(), 404);
        }

        try {
            $this->usar($proveedor, $operador, $esTitular, $usuarioId, $dronId);
        } catch (OperacionDeFlotaInvalida $excepcion) {
            throw new DronNoElegible($excepcion->getMessage(), 404);
        } catch (DronPrincipalInvalido $excepcion) {
            throw new DronNoElegible($excepcion->getMessage(), 409, $excepcion->codigo);
        }

        // `usar` ya comprobó que hay operador.
        return (int) Equipo::query()->where('operador_id', $operador?->id)->where('dron_id', $dronId)->whereNull('vigente_hasta')->orderByDesc('id')->value('id');
    }

    /** @throws OperacionDeFlotaInvalida|DronPrincipalInvalido */
    private function usar(DatosProveedor $proveedor, ?DatosOperador $operador, bool $esTitular, int $actorUsuarioId, int $dronId): Dron
    {
        return DB::transaction(function () use ($proveedor, $operador, $esTitular, $actorUsuarioId, $dronId): Dron {
            // Se bloquean todos sus drones: dos cambios a la vez, o un cambio y una suspensión, van uno detrás del otro.
            $consulta = $esTitular || $operador === null
                ? Dron::query()->where('operador_proveedor_id', $proveedor->id)
                : $this->drones->consulta($proveedor->id, $operador->id);
            $drones = $consulta->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $dron = $drones->get($dronId) ?? throw OperacionDeFlotaInvalida::dronAjeno();

            if ($dron->estado !== EstadoAprobacion::Aprobado) {
                throw DronPrincipalInvalido::dronNoAprobado();
            }

            if ($operador === null || ! $proveedor->admiteAltas() || ! in_array($operador->estado, ['pendiente', 'aprobado'], true)) {
                throw DronPrincipalInvalido::operadorNoDisponible();
            }

            if ($this->delOperador($operador->id) === $dronId) {
                return $dron;
            }

            try {
                $this->equipos->cambiarDron($proveedor, $operador, $dronId, $actorUsuarioId);
            } catch (OperacionDeFlotaInvalida) {
                // El dron es del proveedor, está aprobado y el operador quedó libre: solo puede tenerlo otro operador.
                throw DronPrincipalInvalido::dronEnOtroEquipo();
            }

            return $dron;
        }, 3);
    }

    private function operadorDelTitular(DatosProveedor $proveedor): ?DatosOperador
    {
        $operadores = $this->proveedores->operadoresDe($proveedor->id);

        foreach ($operadores as $operador) {
            if ($operador->usuarioId === $proveedor->usuarioTitularId) {
                return $operador;
            }
        }

        return count($operadores) === 1 ? $operadores[0] : null;
    }
}
