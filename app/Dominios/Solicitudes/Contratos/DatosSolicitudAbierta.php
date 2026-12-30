<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Una solicitud del mercado tal como la ve un operador antes de ofertar. Sin datos
 * privados del cliente: `clienteUsuarioId` es solo para que la negociación evite
 * que un proveedor oferte sobre su propia cuenta de cliente y nunca se serializa.
 */
final readonly class DatosSolicitudAbierta
{
    /**
     * @param  array{latitud: float, longitud: float}|null  $centro
     * @param  array<string, mixed>|null  $terreno  nombre, hectáreas, geometría, referencias de acceso, colindantes, acceso difícil y fotos con URL firmada de corta vida.
     * @param  list<string>  $productos  códigos del catálogo de productos (HU-79).
     */
    public function __construct(
        public int $id,
        public string $estado,
        public int $clienteUsuarioId,
        public ?array $centro,
        public string $hectareasSolicitadas,
        public string $precioHaPropuesto,
        public ?string $departamentoCodigo,
        public ?string $provinciaCodigo,
        public ?string $cultivo,
        public string $tipoAplicacion,
        public string $productoIndicado,
        public string $aportaProducto,
        public ?string $ventanaDesde,
        public ?string $ventanaHasta,
        public bool $urgente,
        public ?string $observaciones,
        public ?string $publicadaEn,
        public ?array $terreno,
        public ?string $montoEstimado = null,
        public ?string $justificacionPrecio = null,
        public ?string $fechaLimite = null,
        public ?string $motivoUrgencia = null,
        public ?string $tipoInsumo = null,
        public array $productos = [],
        public ?int $numeroAplicaciones = null,
        public ?string $limpieza = null,
        public ?string $disposicionLotes = null,
        public ?string $detalleHectareas = null,
        /** Categoría del catálogo (`cultivo` o `pastura`) del cultivo de la solicitud; nula si no está en el catálogo o en el detalle. */
        public ?string $categoriaCultivo = null,
        public bool $ampliaAOtrosDepartamentos = false,
        /** Solo para calcular el cumplimiento del cliente que ve el operador; nunca se serializa tal cual. */
        public int $clienteId = 0,
        /** URL firmada de corta vida (variante media) de la primera foto del terreno; nula si no tiene. */
        public ?string $fotoPortadaUrl = null,
    ) {}
}
