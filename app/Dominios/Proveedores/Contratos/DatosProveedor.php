<?php

namespace App\Dominios\Proveedores\Contratos;

/** Foto de un proveedor para los demás módulos (ver {@see LecturaProveedores}). */
final readonly class DatosProveedor
{
    public function __construct(
        public int $id,
        public ?int $usuarioTitularId,
        public string $tipo,
        public string $nombre,
        public string $estado,
        public string $calificacionPromedio = '0.00',
        public int $calificacionesConteo = 0,
        public string $tasaAceptacion = '1.0000',
        public string $tasaCancelacion = '0.0000',
        public string $disponibilidad = 'disponible',
        /** Teléfono del proveedor: dato de contacto, solo para quien tiene un servicio adjudicado con él. */
        public ?string $telefono = null,
        /** Marca «equipo Agrocom» (ADR 0119). Es interna: no se entrega a la API ni a las apps. */
        public bool $esDeAgrocom = false,
    ) {}

    /** Va primero en las oleadas de avisos y en el orden recomendado: el proveedor `propio` y los del equipo Agrocom. */
    public function tienePrioridad(): bool
    {
        return $this->tipo === 'propio' || $this->esDeAgrocom;
    }

    /** Los estados de la cuenta que ven el mapa y el detalle de las solicitudes abiertas (ADR 0094); ofertar exige `aprobado`. */
    public const ESTADOS_QUE_VEN_EL_MERCADO = ['aprobado', 'pendiente', 'rechazado'];

    /** Ve el mercado (ADR 0094): aprobada, en revisión o con algo por corregir. La suspendida y la dada de baja, no. */
    public function veElMercado(): bool
    {
        return in_array($this->estado, self::ESTADOS_QUE_VEN_EL_MERCADO, true);
    }

    public function estaAprobado(): bool
    {
        return $this->estado === 'aprobado';
    }

    /** Un proveedor admite altas de personal y flota mientras espera aprobación o está aprobado. */
    public function admiteAltas(): bool
    {
        return in_array($this->estado, ['pendiente', 'aprobado'], true);
    }
}
