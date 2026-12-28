<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\ConstanciaDeAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Flota\Aplicacion\MaquinaEstados\MaquinaEstadosDron;
use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Flota\Infraestructura\Eloquent\HistorialEstadoDron;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Facades\DB;

/**
 * Único camino para cambiar el estado de aprobación de un dron (invariante 7;
 * ADR 0029 y 0032). Misma regla que `ResolverAprobacion` de Proveedores: la
 * transición se valida contra la tabla compartida, rechazar, suspender y dar de
 * baja exigen motivo, y cada cambio deja su fila de
 * historial y el aviso al titular del dueño.
 *
 * Aprobar no exige fotos ni que lo haya registrado otra persona (ADR 0103): lo que
 * faltaba, el motivo si lo hay y quién lo registró quedan en el historial del panel,
 * no en el aviso que recibe el operador.
 *
 * Al aprobar el dron de un proveedor `independiente`, garantiza también su
 * equipo automático (ADR 0101): si registrarlo no llegó a crearlo (datos
 * reparados a mano, o un dron que venía de antes de esta regla), queda
 * armado recién al aprobarlo. Si el dron deja de estar aprobado, el operador que volaba
 * con él pasa a otro de los suyos (ADR 0105).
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
     *
     * `$motivoInterno` es el del administrador al aprobar; `$aprobacionTotal`, que viene de «Aprobar todo» y vale también desde `rechazado`.
     */
    public function ejecutar(
        int $dronId,
        AccionAprobacion $accion,
        ?int $actorUsuarioId,
        ?string $motivo = null,
        OrigenCambio $origen = OrigenCambio::Administrador,
        ?string $motivoInterno = null,
        bool $aprobacionTotal = false,
    ): void {
        DB::transaction(function () use ($dronId, $accion, $actorUsuarioId, $motivo, $origen, $motivoInterno, $aprobacionTotal): void {
            $dron = Dron::query()->lockForUpdate()->findOrFail($dronId);
            $anterior = $dron->estado;

            $destino = $this->estados->destino($dron, $accion, $motivo, $aprobacionTotal);

            $sinFotos = $accion === AccionAprobacion::Aprobar && ! $this->fotos->completas($dronId);

            $this->estados->aplicar($dron, $accion, $destino, $actorUsuarioId, $motivo);

            $proveedorDueno = $this->proveedores->proveedor($dron->dueno_proveedor_id);

            if ($proveedorDueno !== null && $destino === EstadoAprobacion::Aprobado) {
                $this->garantizaEquipo->ejecutar($proveedorDueno, $dron->id, $actorUsuarioId);
            } elseif ($proveedorDueno !== null && $anterior === EstadoAprobacion::Aprobado) {
                $this->garantizaEquipo->reemplazarDronNoApto($proveedorDueno, $dron->id, $actorUsuarioId);
            }

            $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;

            $constancia = $accion !== AccionAprobacion::Aprobar ? null : ConstanciaDeAprobacion::texto(
                $sinFotos ? [Texto::de('aprobacion.constancia.fotos')] : [],
                $motivoInterno,
                $dron->created_by,
                $actorUsuarioId,
            );

            $historial = new HistorialEstadoDron([
                'dron_id' => $dronId,
                'estado_anterior' => $anterior,
                'estado_nuevo' => $destino,
                'accion' => $accion,
                'origen' => $origen,
                'actor_usuario_id' => $actorUsuarioId,
                'motivo' => trim("{$motivoLimpio} {$constancia}") ?: null,
            ]);
            $historial->save();

            $titular = $proveedorDueno?->usuarioTitularId;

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
