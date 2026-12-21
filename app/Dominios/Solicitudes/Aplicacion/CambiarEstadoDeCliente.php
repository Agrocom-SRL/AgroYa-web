<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\DocumentosIncompletos;
use App\Dominios\Compartido\Dominio\Excepciones\MotivoRequerido;
use App\Dominios\Compartido\Dominio\Excepciones\TransicionDeAprobacionInvalida;
use App\Dominios\Compartido\Dominio\OrigenCambio;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Verificacion\Contratos\VerificacionDocumental;
use App\Dominios\Solicitudes\Aplicacion\MaquinaEstados\MaquinaEstadosCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aprueba, rechaza, suspende, rehabilita o da de baja a un cliente desde el panel (ADR 0046,
 * punto 11), con el mismo ciclo de aprobación que proveedores y operadores. Un cliente que no
 * está `aprobado` no publica solicitudes ni acepta o contraoferta; lo que ya tiene en curso
 * sigue su camino y se atiende por solicitud (cancelar o intervenir). No es una sanción
 * automática: la decide una persona, con motivo cuando es un rechazo, una suspensión o una
 * baja (invariante 14). Quién puede decidir (el permiso) lo verifica el controlador.
 *
 * Avisa a la cuenta del cliente (`EstadoDeAprobacionCambiado`): la aprobación se notifica por la app.
 */
final class CambiarEstadoDeCliente
{
    public function __construct(
        private readonly MaquinaEstadosCliente $estados,
        private readonly VerificacionDocumental $verificacion,
        private readonly RecordarDocumentosDeClientes $recordatorio,
    ) {}

    /**
     * @throws TransicionDeAprobacionInvalida si la acción no corresponde al estado actual.
     * @throws MotivoRequerido si rechazar, suspender o dar de baja llega sin motivo.
     */
    public function ejecutar(int $clienteId, AccionAprobacion $accion, ?string $motivo, ?int $actorUsuarioId, OrigenCambio $origen = OrigenCambio::Administrador): Cliente
    {
        return DB::transaction(function () use ($clienteId, $accion, $motivo, $actorUsuarioId, $origen): Cliente {
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($clienteId);

            $destino = $this->estados->destino($cliente, $accion, $motivo);
            $historial = $this->estados->aplicar($cliente, $accion, $destino, $actorUsuarioId, $motivo, $origen);

            event(new EstadoDeAprobacionCambiado(
                sujetoTipo: 'cliente',
                sujetoId: $cliente->id,
                nombre: $cliente->razon_social,
                historialId: $historial->id,
                accion: $accion,
                motivo: $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null,
                usuariosDestinatarios: [$cliente->usuario_id],
            ));

            // La app que la tiene abierta se entera al instante de que aprobaron, suspendieron o rehabilitaron la cuenta (ADR 0066).
            event(new EstadoDeCuentaCambio($cliente->usuario_id, EstadoDeCuentaCambio::APROBACION, $cliente->estado->value, $cliente->en_espera_desde !== null, $this->verificacion->sinSubir('cliente', $cliente->id) === []));

            return $cliente;
        });
    }

    /**
     * Aprueba al cliente desde el panel (ADR 0046, punto 16): hace falta su verificación de identidad aprobada, es decir, la selfie
     * y el documento con foto aprobada. Si la persona está en la oficina y no los tiene, el administrador la aprueba igual con el
     * motivo de la comprobación en persona: la verificación queda marcada «verificada por la oficina», con su autor y su motivo, y
     * la app le pide completar su selfie y su documento cuando entre (punto 19).
     *
     * @throws DocumentosIncompletos si falta la verificación y no hay motivo de la oficina.
     * @throws TransicionDeAprobacionInvalida si el cliente no está pendiente.
     */
    public function aprobar(int $clienteId, ?int $actorUsuarioId, ?string $motivoDeLaOficina = null): Cliente
    {
        return DB::transaction(function () use ($clienteId, $actorUsuarioId, $motivoDeLaOficina): Cliente {
            $faltantes = $this->verificacion->faltantes('cliente', $clienteId);
            $motivoDeLaOficina = trim((string) $motivoDeLaOficina);

            if ($faltantes !== [] && $motivoDeLaOficina === '') {
                throw new DocumentosIncompletos(array_map(static fn (string $tipo): TipoDocumento => TipoDocumento::from($tipo), $faltantes));
            }

            $cliente = $this->ejecutar($clienteId, AccionAprobacion::Aprobar, null, $actorUsuarioId);

            if ($faltantes !== []) {
                $cliente->forceFill([
                    'verificada_por_oficina_en' => Carbon::now(),
                    'verificada_por_oficina_por' => $actorUsuarioId,
                    'verificada_por_oficina_motivo' => mb_substr($motivoDeLaOficina, 0, 255),
                ])->save();

                // Entra sin sus documentos y el sistema se los recuerda: el primer aviso sale ahora (ADR 0066).
                $this->recordatorio->alAprobar($cliente);
            }

            return $cliente;
        });
    }

    /** @throws TransicionDeAprobacionInvalida|MotivoRequerido */
    public function suspender(int $clienteId, string $motivo, ?int $actorUsuarioId = null): Cliente
    {
        return $this->ejecutar($clienteId, AccionAprobacion::Suspender, $motivo, $actorUsuarioId);
    }

    /** @throws TransicionDeAprobacionInvalida */
    public function reactivar(int $clienteId, ?int $actorUsuarioId = null): Cliente
    {
        return $this->ejecutar($clienteId, AccionAprobacion::Rehabilitar, null, $actorUsuarioId);
    }
}
