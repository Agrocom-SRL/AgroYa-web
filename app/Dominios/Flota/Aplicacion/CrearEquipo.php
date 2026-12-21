<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Infraestructura\Eloquent\IndiceUnico;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Dominio\Vigencia;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * El titular arma un equipo operativo: un operador y un dron, ambos de su
 * proveedor (especificación §4.4). Reglas:
 * - el operador es del proveedor y el dron lo opera el proveedor;
 * - ninguno está rechazado, suspendido ni dado de baja (un integrante pendiente
 *   sí entra: el equipo no recibe ofertas hasta que todos estén aprobados);
 * - un operador y un dron no pueden estar en dos equipos vigentes a la vez: dos
 *   vigencias que comparten un día se rechazan.
 *
 * La comprobación corre dentro de una transacción con los equipos del operador y
 * del dron bloqueados; un índice único parcial cubre el caso residual de dos
 * pedidos simultáneos con vigencia abierta.
 */
final class CrearEquipo
{
    public function __construct(private readonly LecturaProveedores $proveedores) {}

    /**
     * @throws OperacionDeFlotaInvalida
     */
    public function ejecutar(
        int $actorUsuarioId,
        int $operadorId,
        int $dronId,
        string $vigenteDesde,
        ?string $vigenteHasta = null,
    ): Equipo {
        $proveedor = $this->proveedores->proveedorDelTitular($actorUsuarioId) ?? throw OperacionDeFlotaInvalida::sinProveedor();

        return $this->crear($proveedor, $operadorId, $dronId, $vigenteDesde, $vigenteHasta, $actorUsuarioId);
    }

    /**
     * El mismo alta, con el proveedor ya resuelto por quien dispara la regla
     * (p. ej. el equipo automático del independiente, ADR 0101) en vez de
     * deducirlo del titular de `$actorUsuarioId` — quien actúa (un
     * administrador que aprueba un dron) no tiene por qué ser el titular del
     * proveedor.
     *
     * @throws OperacionDeFlotaInvalida
     */
    public function ejecutarParaProveedor(
        DatosProveedor $proveedor,
        int $operadorId,
        int $dronId,
        string $vigenteDesde,
        ?string $vigenteHasta,
        int $actorUsuarioId,
    ): Equipo {
        return $this->crear($proveedor, $operadorId, $dronId, $vigenteDesde, $vigenteHasta, $actorUsuarioId);
    }

    /**
     * @throws OperacionDeFlotaInvalida
     */
    private function crear(
        DatosProveedor $proveedor,
        int $operadorId,
        int $dronId,
        string $vigenteDesde,
        ?string $vigenteHasta,
        int $actorUsuarioId,
    ): Equipo {
        if (! $proveedor->admiteAltas()) {
            throw OperacionDeFlotaInvalida::proveedorNoAdmiteAltas();
        }

        $vigencia = new Vigencia($vigenteDesde, $vigenteHasta);

        if (! $vigencia->esValida()) {
            throw OperacionDeFlotaInvalida::vigenciaInvalida();
        }

        $operador = $this->proveedores->operador($operadorId);

        if ($operador === null || $operador->proveedorId !== $proveedor->id) {
            throw OperacionDeFlotaInvalida::operadorAjeno();
        }

        $this->exigirOperable($operador->estado, 'operador');

        return DB::transaction(function () use ($proveedor, $operadorId, $dronId, $vigencia, $vigenteDesde, $vigenteHasta, $actorUsuarioId): Equipo {
            $dron = Dron::query()->lockForUpdate()->find($dronId);

            if ($dron === null || $dron->operador_proveedor_id !== $proveedor->id) {
                throw OperacionDeFlotaInvalida::dronAjeno();
            }

            if (! in_array($dron->estado, [EstadoAprobacion::Pendiente, EstadoAprobacion::Aprobado], true)) {
                throw OperacionDeFlotaInvalida::dronNoOperable();
            }

            $this->exigirSinSolape('operador', Equipo::query()->where('operador_id', $operadorId), $vigencia);
            $this->exigirSinSolape('dron', Equipo::query()->where('dron_id', $dronId), $vigencia);

            try {
                return Equipo::query()->create([
                    'proveedor_id' => $proveedor->id,
                    'operador_id' => $operadorId,
                    'dron_id' => $dronId,
                    'vigente_desde' => $vigenteDesde,
                    'vigente_hasta' => $vigenteHasta,
                    'created_by' => $actorUsuarioId,
                    'updated_by' => $actorUsuarioId,
                ]);
            } catch (QueryException $excepcion) {
                if (IndiceUnico::violado($excepcion->getMessage(), IndiceUnico::FLO_EQUIPOS_OPERADOR_ABIERTO)) {
                    throw OperacionDeFlotaInvalida::integranteEnOtroEquipo('operador');
                }

                if (IndiceUnico::violado($excepcion->getMessage(), IndiceUnico::FLO_EQUIPOS_DRON_ABIERTO)) {
                    throw OperacionDeFlotaInvalida::integranteEnOtroEquipo('dron');
                }

                throw $excepcion;
            }
        });
    }

    private function exigirOperable(string $estado, string $rol): void
    {
        if (! in_array($estado, ['pendiente', 'aprobado'], true)) {
            throw OperacionDeFlotaInvalida::integranteNoDisponible($rol);
        }
    }

    /**
     * @param  Builder<Equipo>  $consulta
     */
    private function exigirSinSolape(string $rol, $consulta, Vigencia $nueva): void
    {
        foreach ($consulta->lockForUpdate()->get() as $existente) {
            if ($nueva->solapaCon($existente->vigencia())) {
                throw OperacionDeFlotaInvalida::integranteEnOtroEquipo($rol);
            }
        }
    }
}
