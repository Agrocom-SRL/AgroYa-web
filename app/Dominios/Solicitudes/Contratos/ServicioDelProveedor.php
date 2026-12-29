<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Forma de dato primitiva de un servicio del proveedor para la app del operador (ADR 0003, regla 2;
 * ADR 0052): una solicitud ya adjudicada a su equipo, con el terreno y el contacto del cliente que
 * se entrega solo porque el servicio ya está adjudicado. Hectáreas y montos como string (invariante 6
 * de CLAUDE.md). Trae lo mismo que traía el servicio asignado del antiguo pull de catálogo, más la
 * rescisión y el monto final.
 */
final readonly class ServicioDelProveedor
{
    /**
     * @param  array{nombre: string, hectareas: string, geometria: ?array<string, mixed>, referencias_acceso: ?string, colindantes_sensibles: ?string, acceso_dificil: bool}  $terreno
     * @param  array{nombre: string, telefono: string|null}|null  $contacto  el cliente y su teléfono; solo viaja con el servicio adjudicado.
     * @param  list<array{nombre: string, telefono: string}>  $contactosDeReferencia  los del cliente; igual, solo tras adjudicar.
     * @param  array<string, mixed>|null  $reprogramacionPendiente  la propuesta de nuevo inicio por responder.
     * @param  array<string, mixed>|null  $rescisionMutuaPendiente  la propuesta de terminar de común acuerdo por responder.
     * @param  array{puede_calificar: bool, vence_en: ?string, ya_califico: bool}  $calificacion  si el proveedor aún puede calificar al cliente, hasta cuándo y si ya lo hizo.
     */
    public function __construct(
        public int $id,
        public string $uuidCliente,
        public string $estado,
        public int $equipoId,
        public string $tipoAplicacion,
        public string $hectareasSolicitadas,
        public ?string $cultivo,
        public string $productoIndicado,
        public string $aportaProducto,
        public ?string $ventanaDesde,
        public ?string $ventanaHasta,
        public bool $urgente,
        public ?string $observaciones,
        public array $terreno,
        public string $updatedAt,
        public ?string $precioHaPropuesto = null,
        public ?string $precioHaAcordado = null,
        public ?string $hectareasEjecutadas = null,
        public string $porcentajeAvance = '0.00',
        public ?array $contacto = null,
        public ?string $rescindidaPor = null,
        public ?string $motivoRescision = null,
        public ?string $rescindidaEn = null,
        public ?string $montoFinal = null,
        public bool $puedeCalificarCliente = false,
        public ?string $inicioDesde = null,
        public ?string $inicioHasta = null,
        public ?string $iniciadaEn = null,
        public ?string $iniciadaPor = null,
        public ?string $rescisionCausa = null,
        public ?string $rescisionTramo = null,
        public ?array $reprogramacionPendiente = null,
        public ?array $rescisionMutuaPendiente = null,
        public ?string $limpieza = null,
        public ?string $disposicionLotes = null,
        public ?string $detalleHectareas = null,
        public array $contactosDeReferencia = [],
        public array $calificacion = ['puede_calificar' => false, 'vence_en' => null, 'ya_califico' => false],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'uuid_cliente' => $this->uuidCliente,
            'estado' => $this->estado,
            'equipo_id' => $this->equipoId,
            'tipo_aplicacion' => $this->tipoAplicacion,
            'hectareas_solicitadas' => $this->hectareasSolicitadas,
            'cultivo' => $this->cultivo,
            'producto_indicado' => $this->productoIndicado,
            'aporta_producto' => $this->aportaProducto,
            'ventana_desde' => $this->ventanaDesde,
            'ventana_hasta' => $this->ventanaHasta,
            'urgente' => $this->urgente,
            'limpieza' => $this->limpieza,
            'disposicion_lotes' => $this->disposicionLotes,
            'detalle_hectareas' => $this->detalleHectareas,
            'observaciones' => $this->observaciones,
            'terreno' => $this->terreno,
            'precio_ha_propuesto' => $this->precioHaPropuesto,
            'precio_ha_acordado' => $this->precioHaAcordado,
            'hectareas_ejecutadas' => $this->hectareasEjecutadas,
            'porcentaje_avance' => $this->porcentajeAvance,
            'contacto' => $this->contacto,
            'contactos_de_referencia' => $this->contactosDeReferencia,
            'rescindida_por' => $this->rescindidaPor,
            'motivo_rescision' => $this->motivoRescision,
            'rescindida_en' => $this->rescindidaEn,
            'monto_final' => $this->montoFinal,
            'puede_calificar_cliente' => $this->puedeCalificarCliente,
            'calificacion' => $this->calificacion,
            'inicio_desde' => $this->inicioDesde,
            'inicio_hasta' => $this->inicioHasta,
            'iniciada_en' => $this->iniciadaEn,
            'iniciada_por' => $this->iniciadaPor,
            'rescision_causa' => $this->rescisionCausa,
            'rescision_tramo' => $this->rescisionTramo,
            'reprogramacion_pendiente' => $this->reprogramacionPendiente,
            'rescision_mutua_pendiente' => $this->rescisionMutuaPendiente,
            'updated_at' => $this->updatedAt,
        ];
    }
}
