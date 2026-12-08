<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Foto de una solicitud para los módulos que actúan después de la ejecución
 * (calificaciones, reclamos, métricas): quién la pidió, quién la prestó, cuánto
 * vale y en qué momento se ejecutó y se completó. Primitivos puros: ningún
 * módulo importa `SolicitudServicio` (ADR 0003). Importes en decimal exacto.
 */
final readonly class DatosServicio
{
    public function __construct(
        public int $id,
        public string $estado,
        public int $clienteId,
        public int $clienteUsuarioId,
        public string $clienteNombre,
        public ?int $proveedorId,
        public ?int $equipoId,
        public string $hectareasSolicitadas,
        public ?string $montoEstimado,
        public ?string $montoFinal,
        public ?string $precioHaAcordado,
        public ?string $hectareasEjecutadas,
        public ?string $finalizadaEn,
        public ?string $rescindidaPor = null,
        public ?string $rescindidaEn = null,
        public ?string $rescisionCausa = null,
    ) {}

    /**
     * Desde cuándo corre el plazo para calificar, o `null` si el servicio aún no admite calificaciones:
     * `finalizada_en` si terminó (`finalizada` o `calificada`) o `rescindida_en` si una de las partes lo
     * rescindió (`cancelada` con rescisión, ADR 0052). Una cancelación común no se califica.
     */
    public function calificableDesde(): ?string
    {
        if (in_array($this->estado, ['finalizada', 'calificada'], true)) {
            return $this->finalizadaEn;
        }

        // El mutuo acuerdo (ADR 0057) cierra sin penalización y sin plazo de calificación.
        return $this->estado === 'cancelada' && $this->rescindidaPor !== null && $this->rescisionCausa !== 'mutuo_acuerdo' ? $this->rescindidaEn : null;
    }

    /** Importe sobre el que se calculan reembolsos: el monto final si ya existe y, si no, el estimado congelado. */
    public function montoDeReferencia(): string
    {
        return $this->montoFinal ?? $this->montoEstimado ?? '0.00';
    }
}
