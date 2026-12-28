<?php

namespace App\Dominios\Solicitudes\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * La solicitud ya no está en un estado que admita la acción pedida (rescindir o
 * finalizar el servicio): la API responde 409 con el `codigo` estable que la app traduce
 * en pantalla (`estado_no_permite_rescindir`, `estado_no_permite_finalizar`, `usar_rescindir`).
 */
final class EstadoNoPermiteAccion extends RuntimeException
{
    /** @param  array<string, mixed>|null  $detalle  datos que viajan junto al código (por ejemplo, la consecuencia vigente). */
    private function __construct(public readonly string $codigo, public readonly ?array $detalle = null)
    {
        parent::__construct(Texto::de("solicitudes.errores.{$codigo}"));
    }

    /**
     * Un conflicto de estado del trabajo con su código estable (ADR 0058): `estado_no_permite_iniciar`,
     * `estado_no_permite_reprogramar`, `reprogramacion_pendiente`, `sin_reprogramacion_pendiente`, `propuesta_propia`,
     * `propuesta_vencida`, `rescision_mutua_pendiente`, `sin_rescision_mutua_pendiente`, `ya_iniciada`, `estado_no_permite_avances` (ADR 0104).
     */
    public static function con(string $codigo): self
    {
        return new self($codigo);
    }

    /**
     * Entre la vista previa y la confirmación cambió la consecuencia de rescindir (por ejemplo, pasó el tramo).
     *
     * @param  array<string, mixed>  $consecuencia
     */
    public static function consecuenciaCambio(array $consecuencia): self
    {
        return new self('consecuencia_cambio', $consecuencia);
    }

    public static function rescindir(): self
    {
        return new self('estado_no_permite_rescindir');
    }

    /** Adjudicada o en ejecución: la única salida es rescindir (ADR 0052). */
    public static function usarRescindir(): self
    {
        return new self('usar_rescindir');
    }

    /** Solo una solicitud cancelada se republica (ADR 0064). */
    public static function republicar(): self
    {
        return new self('estado_no_permite_republicar');
    }

    /** Desde `adjudicada` ya no se edita: se rescinde y se vuelve a publicar (ADR 0065). */
    public static function edicion(): self
    {
        return new self('estado_no_permite_edicion');
    }

    public static function finalizar(): self
    {
        return new self('estado_no_permite_finalizar');
    }
}
