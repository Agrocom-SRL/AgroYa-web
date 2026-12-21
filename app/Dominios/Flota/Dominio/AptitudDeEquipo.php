<?php

namespace App\Dominios\Flota\Dominio;

/**
 * Regla de elegibilidad de un equipo (especificación §5.2, §6 y ADR 0030): un
 * proveedor aprobado solo recibe ofertas si tiene al menos un equipo vigente
 * con operador y dron aprobados y los documentos del operador vigentes. Pura: recibe los hechos ya resueltos
 * — quien llama ya decidió si un operador verificado por la oficina sin todos sus documentos cuenta como
 * documentado (ADR 0062, enmienda 2026-12-21).
 */
final class AptitudDeEquipo
{
    /**
     * @return list<MotivoNoApto> vacío si el equipo es apto.
     */
    public static function motivosDeNoAptitud(
        string $estadoProveedor,
        string $estadoOperador,
        string $estadoDron,
        bool $documentosOperadorCompletos,
        Vigencia $vigencia,
        string $hoy,
    ): array {
        $motivos = [];

        if ($estadoProveedor !== 'aprobado') {
            $motivos[] = MotivoNoApto::ProveedorNoAprobado;
        }

        if ($estadoOperador !== 'aprobado') {
            $motivos[] = MotivoNoApto::OperadorNoAprobado;
        }

        if ($estadoDron !== 'aprobado') {
            $motivos[] = MotivoNoApto::DronNoAprobado;
        }

        if (! $documentosOperadorCompletos) {
            $motivos[] = MotivoNoApto::DocumentosOperadorVencidos;
        }

        if (! $vigencia->estaVigenteEl($hoy)) {
            $motivos[] = MotivoNoApto::FueraDeVigencia;
        }

        return $motivos;
    }

    /** Un proveedor aprobado cuyo equipo no es apto no recibe ofertas. */
    public static function esApto(
        string $estadoProveedor,
        string $estadoOperador,
        string $estadoDron,
        bool $documentosOperadorCompletos,
        Vigencia $vigencia,
        string $hoy,
    ): bool {
        return self::motivosDeNoAptitud(
            $estadoProveedor, $estadoOperador, $estadoDron,
            $documentosOperadorCompletos, $vigencia, $hoy,
        ) === [];
    }
}
