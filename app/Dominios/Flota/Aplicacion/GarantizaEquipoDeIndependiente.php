<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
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
 * Decisión del dueño (2026-12-21): es la cuenta operador la que manda, sin
 * importar `tipo` — también para una empresa (`tercero`) o para Agrocom
 * (`propio`), igual que para el `independiente` (ADR 0101, enmienda). Cuando
 * el proveedor tiene una única cuenta operador, su equipo no lo arma nadie a
 * mano: lo arma el sistema al registrar su dron ({@see RegistrarDron}) y al
 * aprobarlo ({@see ResolverAprobacionDron}).
 *
 * Con más de una cuenta operador (una empresa o Agrocom con varios) tampoco
 * se deja de armar: un operador puede tener más de un dron, así que el
 * equipo se arma para quien registró este dron en particular —
 * `flo_drones.created_by`, emparejado con el `usuario_id` de uno de los
 * operadores del proveedor (enmienda del 2026-12-21). Si el dron no trae esa
 * huella, o nadie de los operadores vivos la tiene, no se inventa un
 * reparto: se deja para que alguien lo decida a mano con {@see CrearEquipo}.
 *
 * Idempotente: si el operador ya tiene un equipo abierto con ese mismo dron,
 * no hace nada. Si ya vuela con otro dron aprobado, tampoco lo pisa. Pero si su
 * equipo es con un dron que no está aprobado y este sí lo está, lo cambia (ADR
 * 0103): el equipo anterior se cierra ayer y, si empezó hoy o después, se retira
 * con borrado lógico, porque dos vigencias no comparten un día. Nunca frena el registro ni la aprobación del dron: que la
 * flota no pueda garantizar el equipo automático no es motivo para rechazar
 * la operación que lo disparó.
 *
 * El dron del equipo vigente es además el dron principal del operador (ADR 0105): {@see cambiarDron()} es el
 * cambio que pide el titular y {@see reemplazarDronNoApto()} el que hace el sistema cuando el dron deja de servir.
 */
final class GarantizaEquipoDeIndependiente
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly CrearEquipo $crearEquipo,
        private readonly DronesDelOperador $drones,
    ) {}

    public function ejecutar(DatosProveedor $proveedor, int $dronId, ?int $actorUsuarioId): void
    {
        $operador = $this->operadorPara($proveedor->id, $dronId);

        if ($operador !== null) {
            $this->vincular($proveedor, $operador, $dronId, $actorUsuarioId);
        }
    }

    /** Une a este operador con este dron, si hace falta y se puede; nunca lanza por un integrante ocupado. */
    public function vincular(DatosProveedor $proveedor, DatosOperador $operador, int $dronId, ?int $actorUsuarioId): void
    {
        $yaVinculado = Equipo::query()
            ->where('operador_id', $operador->id)
            ->where('dron_id', $dronId)
            ->whereNull('vigente_hasta')
            ->exists();

        if ($yaVinculado) {
            return;
        }

        try {
            // Si el alta falla (el dron es de otro equipo), el cierre del anterior también se deshace.
            DB::transaction(function () use ($proveedor, $operador, $dronId, $actorUsuarioId): void {
                $this->cerrarEquiposSinDronAprobado($operador->id, $dronId);
                $this->armar($proveedor, $operador, $dronId, $actorUsuarioId);
            });
        } catch (OperacionDeFlotaInvalida) {
            // El operador ya vuela con otro dron aprobado, o el dron ya está
            // vinculado a otro operador: se deja para que alguien lo decida a mano.
        }
    }

    /**
     * El titular elige otro dron: cierra el equipo del operador, sirva o no, y arma uno con `$dronId`. Quien llama abre la
     * transacción y ya comprobó que el dron está aprobado.
     *
     * @throws OperacionDeFlotaInvalida si el dron está en el equipo vigente de otro operador o la cuenta no puede armar equipos.
     */
    public function cambiarDron(DatosProveedor $proveedor, DatosOperador $operador, int $dronId, int $actorUsuarioId): void
    {
        $this->cerrarEquipos($operador->id, soloSinDronAprobado: false);
        $this->armar($proveedor, $operador, $dronId, $actorUsuarioId);
    }

    /**
     * `$dronId` dejó de estar aprobado: cada operador que volaba con él pasa a otro de sus drones aprobados y recibe un aviso. Sin otro, su equipo
     * queda como está: no sirve para ofertar, pero lo recupera si el dron se rehabilita.
     */
    public function reemplazarDronNoApto(DatosProveedor $proveedor, int $dronId, ?int $actorUsuarioId): void
    {
        $operadorIds = $this->vigentesOFuturos()->where('dron_id', $dronId)->pluck('operador_id')->unique();

        foreach ($operadorIds as $operadorId) {
            $operador = $this->proveedores->operador((int) $operadorId);

            if ($operador === null) {
                continue;
            }

            $candidatos = $this->drones->consulta($proveedor->id, $operador->id)
                ->where('estado', EstadoAprobacion::Aprobado->value)
                ->whereKeyNot($dronId)
                ->orderBy('id')
                ->get();

            foreach ($candidatos as $candidato) {
                $this->vincular($proveedor, $operador, $candidato->id, $actorUsuarioId);

                $equipo = $this->vigentesOFuturos()->where('operador_id', $operador->id)->where('dron_id', $candidato->id)->first();

                if ($equipo !== null) {
                    $this->avisarCambio($operador, $equipo, $candidato, $dronId);

                    break;
                }
            }
        }
    }

    /** Cambiarlo él mismo no avisa: esto es solo para el cambio que hizo el sistema. */
    private function avisarCambio(DatosOperador $operador, Equipo $equipo, Dron $nuevo, int $dronAnteriorId): void
    {
        $anterior = Dron::query()->findOrFail($dronAnteriorId);

        event(new AvisoDeSujeto(
            'dron_principal_cambiado',
            "dron_principal_cambiado:{$equipo->id}",
            ['nuevo' => trim("{$nuevo->marca} {$nuevo->modelo}"), 'anterior' => trim("{$anterior->marca} {$anterior->modelo}")],
            'dron',
            $nuevo->id,
            [$operador->usuarioId],
        ));
    }

    /** @throws OperacionDeFlotaInvalida */
    private function armar(DatosProveedor $proveedor, DatosOperador $operador, int $dronId, ?int $actorUsuarioId): void
    {
        $this->crearEquipo->ejecutarParaProveedor(
            $proveedor,
            $operador->id,
            $dronId,
            Carbon::today()->toDateString(),
            null,
            $actorUsuarioId ?? $proveedor->usuarioTitularId ?? $operador->usuarioId,
        );
    }

    /** @return Builder<Equipo> */
    private function vigentesOFuturos(): Builder
    {
        return Equipo::query()
            ->where(static fn (Builder $consulta) => $consulta->whereNull('vigente_hasta')->orWhereDate('vigente_hasta', '>=', Carbon::today()));
    }

    /** Solo si el dron nuevo está aprobado: cambiar un equipo que no sirve por otro que tampoco no ayuda a nadie. */
    private function cerrarEquiposSinDronAprobado(int $operadorId, int $dronNuevoId): void
    {
        if (Dron::query()->find($dronNuevoId)?->estado !== EstadoAprobacion::Aprobado) {
            return;
        }

        $this->cerrarEquipos($operadorId, soloSinDronAprobado: true);
    }

    private function cerrarEquipos(int $operadorId, bool $soloSinDronAprobado): void
    {
        $hoy = Carbon::today();
        $equipos = $this->vigentesOFuturos()->with('dron')->where('operador_id', $operadorId)->lockForUpdate()->get();

        foreach ($equipos as $equipo) {
            if ($soloSinDronAprobado && $equipo->dron->estado === EstadoAprobacion::Aprobado) {
                continue;
            }

            if ($equipo->vigente_desde->gte($hoy)) {
                $equipo->delete();

                continue;
            }

            $equipo->vigente_hasta = $hoy->copy()->subDay();
            $equipo->save();
        }
    }

    /**
     * El operador al que le corresponde este dron, si hay uno inequívoco — útil también para quien solo
     * quiere saber si {@see ejecutar()} armaría algo, sin disparar el alta (p. ej. `--simular` del comando de
     * reparación).
     */
    public function operadorPara(int $proveedorId, int $dronId): ?DatosOperador
    {
        return $this->operadorParaElDron($this->proveedores->operadoresDe($proveedorId), $dronId);
    }

    /**
     * Con una única cuenta operador vigente no hay ambigüedad: es esa. Con
     * más de una, solo hay una cuenta inequívoca si el dron trae quién lo
     * registró y esa persona es uno de los operadores vivos del proveedor.
     *
     * @param  list<DatosOperador>  $operadores
     */
    private function operadorParaElDron(array $operadores, int $dronId): ?DatosOperador
    {
        if (count($operadores) === 1) {
            return $operadores[0];
        }

        if ($operadores === []) {
            return null;
        }

        $registradoPor = Dron::query()->whereKey($dronId)->value('created_by');

        if ($registradoPor === null) {
            return null;
        }

        foreach ($operadores as $operador) {
            if ($operador->usuarioId === (int) $registradoPor) {
                return $operador;
            }
        }

        return null;
    }
}
