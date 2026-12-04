<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Estado de una solicitud de servicio (`negociacion-contrato.md` §1): el cliente
 * la abre con un precio por hectárea, los operadores ofertan, el cliente adjudica y
 * el operador ejecuta y finaliza. Solo `MaquinaEstadosSolicitud` lo cambia,
 * consultando {@see TransicionesSolicitud}.
 */
enum EstadoSolicitud: string
{
    case Borrador = 'borrador';
    case Abierta = 'abierta';
    case ConOfertas = 'con_ofertas';
    case Adjudicada = 'adjudicada';
    case EnEjecucion = 'en_ejecucion';
    case Finalizada = 'finalizada';
    case Calificada = 'calificada';
    case Cancelada = 'cancelada';
    case EnReclamo = 'en_reclamo';

    /** Sin más pasos posibles (salvo el reclamo, que sale de `finalizada` y `calificada`). */
    public function esTerminal(): bool
    {
        return in_array($this, [self::Calificada, self::Cancelada], true);
    }

    /** Visible en el mapa de los operadores y abierta a ofertas. */
    public function enMercado(): bool
    {
        return $this === self::Abierta || $this === self::ConOfertas;
    }

    /** Hay un proveedor y un equipo fijados: la app de campo recibe solo estas. */
    public function tieneEquipo(): bool
    {
        return in_array($this, self::conEquipo(), true);
    }

    /**
     * Estados en que un equipo ejecuta o está por ejecutar el servicio.
     *
     * @return list<self>
     */
    public static function conEquipo(): array
    {
        return [self::Adjudicada, self::EnEjecucion];
    }

    /** Estados en que aún se cancela con motivo; un servicio en ejecución solo se cierra por rescisión (ADR 0052). */
    public function admiteCancelacion(): bool
    {
        return $this !== self::EnEjecucion && TransicionesSolicitud::permitida($this, self::Cancelada);
    }

    /** Estados en que cualquiera de las dos partes puede rescindir el servicio (ADR 0052). */
    public function admiteRescision(): bool
    {
        return in_array($this, self::conEquipo(), true);
    }

    /** Tono del badge del panel (`atoms/badge`). */
    public function tono(): string
    {
        return match ($this) {
            self::Borrador => 'neutral',
            self::Abierta, self::ConOfertas => 'info',
            self::EnReclamo => 'warning',
            self::Adjudicada, self::EnEjecucion, self::Finalizada => 'primary-2',
            self::Calificada => 'success',
            self::Cancelada => 'danger',
        };
    }
}
