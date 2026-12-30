<?php

namespace App\Dominios\Proveedores\Aplicacion\MaquinaEstados;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\DecisionDeAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\TransicionesAprobacion;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Operador;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Única clase que crea y cambia el `estado` de aprobación de un proveedor
 * o operador (invariante 7 de CLAUDE.md; ADR 0032): consulta la tabla
 * de {@see TransicionesAprobacion} (a través de {@see DecisionDeAprobacion})
 * antes de escribir. Todo nace `pendiente`; el estado nunca llega de un
 * formulario.
 *
 * La transición se resuelve en dos tiempos porque aprobar exige, además de la
 * tabla, que los documentos obligatorios estén vigentes: `destino()` valida y
 * `aplicar()` escribe, y el caso de uso mete la verificación documental en el
 * medio.
 */
final class MaquinaEstadosAprobacion
{
    /** @param  array<string, mixed>  $atributos  sin `estado`: lo fija esta clase. */
    public function registrarProveedor(array $atributos): Proveedor
    {
        return Proveedor::query()->create([...$atributos, 'estado' => EstadoAprobacion::Pendiente]);
    }

    /** @param  array<string, mixed>  $atributos  sin `estado`: lo fija esta clase. */
    public function registrarOperador(array $atributos): Operador
    {
        return Operador::query()->create([...$atributos, 'estado' => EstadoAprobacion::Pendiente]);
    }

    /**
     * El proveedor propio de un operador que se separa de la cuenta interna (ADR 0119): nace con la decisión de aprobación que
     * el operador ya tenía, porque son la misma persona.
     *
     * @param  array<string, mixed>  $atributos  sin `estado`: lo copia del operador.
     */
    public function registrarProveedorDeOperador(Operador $operador, array $atributos): Proveedor
    {
        return Proveedor::query()->create([
            ...$atributos,
            'estado' => $operador->estado,
            'motivo_estado' => $operador->motivo_estado,
            'aprobado_por' => $operador->aprobado_por,
            'aprobado_en' => $operador->aprobado_en,
        ]);
    }

    /**
     * Estado al que llevaría la acción, sin escribir nada.
     *
     * @throws TransicionDeAprobacionInvalida si la acción no corresponde al estado actual.
     * @throws MotivoRequerido si rechazar, suspender o dar de baja llega sin motivo.
     */
    public function destino(Proveedor|Operador $sujeto, AccionAprobacion $accion, ?string $motivo, bool $aprobacionTotal = false): EstadoAprobacion
    {
        return DecisionDeAprobacion::validar($sujeto->estado, $accion, $motivo, $aprobacionTotal);
    }

    /** Escribe el estado que devolvió {@see destino()}. Aprobar deja quién y cuándo. */
    public function aplicar(Proveedor|Operador $sujeto, AccionAprobacion $accion, EstadoAprobacion $destino, ?int $actorUsuarioId, ?string $motivo): void
    {
        $sujeto->estado = $destino;
        $sujeto->motivo_estado = DecisionDeAprobacion::motivoAGuardar($accion, $motivo);

        if ($accion === AccionAprobacion::Aprobar) {
            $sujeto->aprobado_por = $actorUsuarioId;
            $sujeto->aprobado_en = Carbon::now();
        }

        $sujeto->save();
    }

    /**
     * Al eliminar la cuenta: quita el motivo del estado vigente sin cambiar el estado.
     *
     * @param  list<int>  $proveedorIds
     * @param  list<int>  $operadorIds
     */
    public function borrarMotivos(array $proveedorIds, array $operadorIds): void
    {
        DB::table('prv_proveedores')->whereIn('id', $proveedorIds)->update(['motivo_estado' => null]);
        DB::table('prv_operadores')->whereIn('id', $operadorIds)->update(['motivo_estado' => null]);
    }
}
