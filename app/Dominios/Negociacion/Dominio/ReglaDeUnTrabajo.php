<?php

namespace App\Dominios\Negociacion\Dominio;

use DateTimeImmutable;

/**
 * Un trabajo a la vez (ADR 0118): con un trabajo en marcha solo se puede ofertar o cerrar otro que termine más de 3 días
 * antes de su inicio. Sin fecha en cualquiera de los dos, no. Con varios en marcha manda el inicio más próximo. Pura: fechas `Y-m-d`.
 */
final class ReglaDeUnTrabajo
{
    /** Días de anticipación del fin del nuevo trabajo sobre el inicio del que está en marcha: más de 3. */
    private const int DIAS_ANTES = 4;

    /**
     * @param  list<string|null>  $inicios  inicio de cada trabajo en marcha
     * @param  string|null  $fin  último día de la ventana del trabajo que se quiere tomar
     */
    public static function admite(array $inicios, ?string $fin): bool
    {
        if ($inicios === []) {
            return true;
        }

        $limite = self::limite($inicios);

        return $fin !== null && $limite !== null && $fin <= $limite;
    }

    /**
     * La última fecha de fin admitida, o `null` si ninguna lo es: falta un inicio o el límite ya pasó.
     *
     * @param  non-empty-list<string|null>  $inicios
     */
    public static function puedeOfertarHasta(array $inicios, string $hoy): ?string
    {
        $limite = self::limite($inicios);

        return $limite === null || $limite < $hoy ? null : $limite;
    }

    /** @param  non-empty-list<string|null>  $inicios */
    private static function limite(array $inicios): ?string
    {
        $conFecha = array_filter($inicios, static fn (?string $inicio): bool => $inicio !== null);

        if (count($conFecha) !== count($inicios)) {
            return null;
        }

        return (new DateTimeImmutable(min($conFecha)))->modify('-'.self::DIAS_ANTES.' days')->format('Y-m-d');
    }
}
