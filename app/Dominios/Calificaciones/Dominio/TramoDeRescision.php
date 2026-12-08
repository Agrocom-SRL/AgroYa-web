<?php

namespace App\Dominios\Calificaciones\Dominio;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * El tramo de una rescisión (ADR 0057): lo calcula el servidor al rescindir y decide el peso en el promedio (estrellas de 1
 * que suma) y los puntos de reincidencia. Pura, sin base ni framework.
 */
enum TramoDeRescision: string
{
    case Gracia = 'gracia';
    case Anticipada = 'anticipada';
    case Cercana = 'cercana';
    case Iniciada = 'iniciada';
    /** Penalizaciones anteriores al ADR 0057: peso 1, 0 puntos. */
    case SinTramo = 'sin_tramo';

    public function peso(): int
    {
        return match ($this) {
            self::Gracia => 0,
            self::Anticipada, self::SinTramo => 1,
            self::Cercana => 2,
            self::Iniciada => 3,
        };
    }

    public function puntos(): int
    {
        return $this === self::SinTramo ? 0 : $this->peso();
    }

    /**
     * @param  bool  $iniciada  ya se marcó «Trabajo iniciado».
     * @param  DateTimeInterface|null  $inicioDesde  el instante en que abre el rango acordado (null si el trabajo no tiene rango).
     */
    public static function calcular(DateTimeInterface $ahora, DateTimeInterface $adjudicadaEn, ?DateTimeInterface $inicioDesde, bool $iniciada, int $graciaHoras, int $cercanaHoras): self
    {
        if ($iniciada) {
            return self::Iniciada;
        }

        $ahoraTs = DateTimeImmutable::createFromInterface($ahora)->getTimestamp();

        if ($ahoraTs - DateTimeImmutable::createFromInterface($adjudicadaEn)->getTimestamp() <= $graciaHoras * 3600) {
            return self::Gracia;
        }

        if ($inicioDesde !== null && DateTimeImmutable::createFromInterface($inicioDesde)->getTimestamp() - $ahoraTs <= $cercanaHoras * 3600) {
            return self::Cercana;
        }

        return self::Anticipada;
    }
}
