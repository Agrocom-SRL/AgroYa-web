<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Carbon;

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
 * no hace nada. Si el operador (o el dron) ya está en un equipo abierto con
 * otro integrante — el caso de un operador con más de un dron — tampoco lo
 * pisa: la regla deja esa decisión para que alguien la tome a mano, nunca la
 * toma sola. Nunca frena el registro ni la aprobación del dron: que la
 * flota no pueda garantizar el equipo automático no es motivo para rechazar
 * la operación que lo disparó.
 */
final class GarantizaEquipoDeIndependiente
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly CrearEquipo $crearEquipo,
    ) {}

    public function ejecutar(DatosProveedor $proveedor, int $dronId, ?int $actorUsuarioId): void
    {
        $operador = $this->operadorPara($proveedor->id, $dronId);

        if ($operador === null) {
            return;
        }

        $yaVinculado = Equipo::query()
            ->where('operador_id', $operador->id)
            ->where('dron_id', $dronId)
            ->whereNull('vigente_hasta')
            ->exists();

        if ($yaVinculado) {
            return;
        }

        try {
            $this->crearEquipo->ejecutarParaProveedor(
                $proveedor,
                $operador->id,
                $dronId,
                Carbon::today()->toDateString(),
                null,
                $actorUsuarioId ?? $proveedor->usuarioTitularId ?? $operador->usuarioId,
            );
        } catch (OperacionDeFlotaInvalida) {
            // El operador o el dron ya están en otro equipo abierto (un
            // operador con más de un dron, o el mismo dron ya vinculado
            // a otro operador): se deja para que alguien lo decida a mano.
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
