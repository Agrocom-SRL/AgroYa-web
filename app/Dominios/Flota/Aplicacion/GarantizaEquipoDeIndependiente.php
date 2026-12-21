<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Carbon;

/**
 * Decisión del dueño (2026-12-21): es la cuenta operador la que manda, sin
 * importar `tipo` — también para una empresa (`tercero`) o para Agrocom
 * (`propio`), igual que para el `independiente` (ADR 0101, enmienda). Cuando
 * el proveedor tiene una única cuenta operador, su equipo no lo arma nadie a
 * mano: lo arma el sistema al registrar su dron ({@see RegistrarDron}) y al
 * aprobarlo ({@see ResolverAprobacionDron}). Esto no inventa un reparto para
 * una empresa con varios operadores: ahí no hay una única cuenta a la que
 * asignarle el dron sola, así que esta clase no hace nada y el titular sigue
 * armando el equipo él mismo con {@see CrearEquipo} (que operador usa qué
 * dron es, ahí sí, una decisión manual).
 *
 * Idempotente: si el operador ya tiene un equipo abierto con ese mismo dron,
 * no hace nada. Si el operador (o el dron) ya está en un equipo abierto con
 * otro integrante — el caso de un independiente con más de un dron — tampoco
 * lo pisa: la regla deja esa decisión para que alguien la tome a mano, nunca
 * la toma sola. Nunca frena el registro ni la aprobación del dron: que la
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
        $operadores = $this->proveedores->operadoresDe($proveedor->id);

        // Con cero o con más de un operador no hay una única cuenta a la que
        // asignarle el dron sola: se deja para que alguien lo decida a mano.
        if (count($operadores) !== 1) {
            return;
        }

        $operador = $operadores[0];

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
            // independiente con más de un dron, o el mismo dron ya vinculado
            // a otro operador): se deja para que alguien lo decida a mano.
        }
    }
}
