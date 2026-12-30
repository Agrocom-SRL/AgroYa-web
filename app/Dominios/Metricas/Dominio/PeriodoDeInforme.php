<?php

namespace App\Dominios\Metricas\Dominio;

use DateTimeImmutable;
use DateTimeZone;

/**
 * El periodo del informe del equipo: dos días completos, en la zona horaria de quien lo mira. Por defecto, los últimos 90 días
 * (hoy incluido). Una fecha que no se entiende toma la de por defecto, y si vienen al revés se ordenan. Pura.
 */
final readonly class PeriodoDeInforme
{
    public const DIAS_POR_DEFECTO = 90;

    private function __construct(
        public string $desde,
        public string $hasta,
        /** Primer instante del periodo, en UTC. */
        public DateTimeImmutable $inicio,
        /** Último segundo del periodo, en UTC. */
        public DateTimeImmutable $fin,
    ) {}

    public static function de(?string $desde, ?string $hasta, DateTimeImmutable $ahora, string $zona): self
    {
        $local = new DateTimeZone($zona);
        $hoy = $ahora->setTimezone($local)->setTime(0, 0);
        $hasta = self::dia($hasta, $local) ?? $hoy;
        $desde = self::dia($desde, $local) ?? $hasta->modify('-'.(self::DIAS_POR_DEFECTO - 1).' days');

        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        $utc = new DateTimeZone('UTC');

        return new self(
            $desde->format('Y-m-d'),
            $hasta->format('Y-m-d'),
            $desde->setTimezone($utc),
            $hasta->setTime(23, 59, 59)->setTimezone($utc),
        );
    }

    private static function dia(?string $texto, DateTimeZone $zona): ?DateTimeImmutable
    {
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $texto, $zona);

        return $dia !== false && $dia->format('Y-m-d') === $texto ? $dia : null;
    }
}
