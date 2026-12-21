<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Aplicacion\SeparacionDeFunciones;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Flota\Aplicacion\MaquinaEstados\MaquinaEstadosDron;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\HistorialEstadoDron;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Facades\DB;

/**
 * Único camino para cambiar el estado de aprobación de un dron (invariante 7;
 * ADR 0029 y 0032). Misma regla que `ResolverAprobacion` de Proveedores: la
 * transición se valida contra la tabla compartida, rechazar, suspender y dar de
 * baja exigen motivo, aprobar exige al menos una foto aprobada (ADR 0091; el dron
 * no lleva documentos, ADR 0053), y cada cambio deja su fila de
 * historial y el aviso al titular del dueño.
 *
 * Al aprobar el dron de un proveedor `independiente`, garantiza también su
 * equipo automático (ADR 0101): si registrarlo no llegó a crearlo (datos
 * reparados a mano, o un dron que venía de antes de esta regla), queda
 * armado recién al aprobarlo.
 */
final class ResolverAprobacionDron
{
    public function __construct(
        private readonly LecturaProveedores $proveedores,
        private readonly MaquinaEstadosDron $estados,
        private readonly FotosObligatorias $fotos,
        private readonly GarantizaEquipoDeIndependiente $garantizaEquipo,
    ) {}

    /**
     * @throws TransicionDeAprobacionInvalida
     * @throws MotivoRequerido
     * @throws AprobacionPropia si el actor aprueba lo que él mismo registró en el panel.
     * @throws OperacionDeFlotaInvalida si se aprueba sin al menos una foto aprobada (ADR 0091).
     */
    public function ejecutar(
        int $dronId,
        AccionAprobacion $accion,
        ?int $actorUsuarioId,
        ?string $motivo = null,
        OrigenCambio $origen = OrigenCambio::Administrador,
    ): void {
        DB::transaction(function () use ($dronId, $accion, $actorUsuarioId, $motivo, $origen): void {
            $dron = Dron::query()->lockForUpdate()->findOrFail($dronId);
            $anterior = $dron->estado;

            $destino = $this->estados->destino($dron, $accion, $motivo);

            SeparacionDeFunciones::exigir($accion, $dron->created_by, $actorUsuarioId, esDron: true);

            if ($destino === EstadoAprobacion::Aprobado) {
                // Rehabilitar a uno que ya estuvo aprobado no vuelve a pedir las fotos: las pidió la primera vez.
                if ($accion === AccionAprobacion::Aprobar && ! $this->fotos->completas($dronId)) {
                    throw OperacionDeFlotaInvalida::fotosIncompletas();
                }
            }

            $this->estados->aplicar($dron, $accion, $destino, $actorUsuarioId, $motivo);

            if ($destino === EstadoAprobacion::Aprobado) {
                $proveedorDueno = $this->proveedores->proveedor($dron->dueno_proveedor_id);

                if ($proveedorDueno !== null) {
                    $this->garantizaEquipo->ejecutar($proveedorDueno, $dron->id, $actorUsuarioId);
                }
            }

            $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;

            $historial = new HistorialEstadoDron([
                'dron_id' => $dronId,
                'estado_anterior' => $anterior,
                'estado_nuevo' => $destino,
                'accion' => $accion,
                'origen' => $origen,
                'actor_usuario_id' => $actorUsuarioId,
                'motivo' => $motivoLimpio,
            ]);
            $historial->save();

            $titular = $this->proveedores->proveedor($dron->dueno_proveedor_id)?->usuarioTitularId;

            event(new EstadoDeAprobacionCambiado(
                sujetoTipo: 'dron',
                sujetoId: $dronId,
                nombre: trim("{$dron->marca} {$dron->modelo}"),
                historialId: $historial->id,
                accion: $accion,
                motivo: $motivoLimpio,
                usuariosDestinatarios: $titular === null ? [] : [$titular],
                porElSistema: $origen === OrigenCambio::Sistema,
            ));
        });
    }
}
