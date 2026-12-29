<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatAbierto;
use App\Dominios\Negociacion\Dominio\Excepciones\NegociacionInvalida;
use App\Dominios\Negociacion\Dominio\MotivoDeReporte;
use App\Dominios\Negociacion\Dominio\ObjetoDeReporte;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Mensaje;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Reporte;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Reportar un mensaje, una foto del chat o la conversación (ADR 0047, puntos 15 a 17; política «Contenido de usuarios,
 * conducta, reportes y bloqueos»). Solo las dos partes del servicio reportan (otra cuenta recibe 404, y un mensaje de
 * otra conversación también). El reporte llega a soporte, que lo resuelve desde el panel; a quien se reporta no se le dice
 * quién lo hizo. Reportar no oculta nada ni restringe ninguna cuenta.
 *
 * Idempotente por reportante y objeto: reportar de nuevo lo que ya reportaste y sigue abierto devuelve ese reporte. Se
 * puede reportar aunque el chat esté cerrado o bloqueado: es justo cuando más se necesita. No se reporta un mensaje propio
 * ni una línea de sistema.
 */
final class ReportarChat
{
    public function __construct(private readonly Participantes $participantes) {}

    /**
     * @return array{0: Reporte, 1: bool} el reporte abierto y si se creó ahora.
     *
     * @throws NegociacionInvalida
     */
    public function reportarMensaje(int $usuarioId, int $mensajeId, string $motivo, ?string $detalle, bool $consentimiento): array
    {
        $mensaje = Mensaje::query()->find($mensajeId) ?? throw NegociacionInvalida::ajeno('mensaje_ajeno');

        try {
            [, $lado] = $this->participantes->lado($usuarioId, $mensaje->solicitud_id);
        } catch (NegociacionInvalida) {
            throw NegociacionInvalida::ajeno('mensaje_ajeno');
        }

        if ($mensaje->tipo === 'sistema' || $mensaje->autor_usuario_id === $usuarioId) {
            throw NegociacionInvalida::dato('mensaje_no_reportable', 'mensaje_id');
        }

        return $this->registrar($usuarioId, $lado, $mensaje->solicitud_id, ObjetoDeReporte::Mensaje, $mensaje->id, $mensaje->autor_usuario_id, $motivo, $detalle, $consentimiento);
    }

    /**
     * @return array{0: Reporte, 1: bool}
     *
     * @throws NegociacionInvalida
     */
    public function reportarConversacion(int $usuarioId, int $solicitudId, string $motivo, ?string $detalle, bool $consentimiento): array
    {
        [$solicitud, $lado] = $this->participantes->lado($usuarioId, $solicitudId);

        // Al cliente, la contraparte son varias cuentas del proveedor: no se señala a una.
        $reportado = $lado === Participantes::PROVEEDOR ? $solicitud->clienteUsuarioId : null;

        return $this->registrar($usuarioId, $lado, $solicitudId, ObjetoDeReporte::Conversacion, null, $reportado, $motivo, $detalle, $consentimiento);
    }

    /** @return array{0: Reporte, 1: bool} */
    private function registrar(int $usuarioId, string $lado, int $solicitudId, ObjetoDeReporte $objeto, ?int $mensajeId, ?int $reportadoId, string $motivo, ?string $detalle, bool $consentimiento): array
    {
        $motivoDeReporte = MotivoDeReporte::tryFrom($motivo) ?? throw NegociacionInvalida::dato('motivo_de_reporte_invalido', 'motivo');
        $detalle = $detalle === null ? null : trim($detalle);

        if ($detalle !== null && mb_strlen($detalle) > 280) {
            throw NegociacionInvalida::dato('detalle_de_reporte_largo', 'detalle', ['maximo' => 280]);
        }

        if (! $consentimiento) {
            throw NegociacionInvalida::dato('consentimiento_requerido', 'consentimiento');
        }

        $clave = $objeto === ObjetoDeReporte::Mensaje ? "mensaje:{$mensajeId}" : "conversacion:{$solicitudId}";

        $abierto = Reporte::query()->where('reportante_usuario_id', $usuarioId)->where('clave_abierta', $clave)->first();
        if ($abierto !== null) {
            return [$abierto, false];
        }

        try {
            $reporte = Reporte::query()->create([
                'solicitud_id' => $solicitudId,
                'reportante_usuario_id' => $usuarioId,
                'reportante_rol' => $lado,
                'reportado_usuario_id' => $reportadoId,
                'objeto' => $objeto->value,
                'mensaje_id' => $mensajeId,
                'motivo' => $motivoDeReporte->value,
                'detalle' => $detalle === '' ? null : $detalle,
                'consentimiento_lectura' => true,
                'clave_abierta' => $clave,
            ])->refresh();

            event(new ReporteDelChatAbierto($reporte->id, $solicitudId, $usuarioId));

            return [$reporte, true];
        } catch (UniqueConstraintViolationException) {
            return [Reporte::query()->where('reportante_usuario_id', $usuarioId)->where('clave_abierta', $clave)->firstOrFail(), false];
        }
    }
}
