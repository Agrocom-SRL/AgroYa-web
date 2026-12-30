<?php

namespace App\Dominios\Calificaciones\Contratos;

use App\Dominios\Compartido\Dominio\Excepciones\CuentaRestringida;

/**
 * Lo que los módulos que dejan operar en el mercado preguntan sobre una cuenta (ADR 0058): si tiene una restricción que un
 * administrador confirmó (suspensión de 14 días o revisión) y si lleva la insignia de cumplimiento bajo por reincidencia.
 */
interface RestriccionesDeCuenta
{
    /** @throws CuentaRestringida `403 cuenta_restringida` si un administrador confirmó una suspensión vigente de la cuenta. */
    public function exigirSinRestriccion(int $usuarioId): void;

    /** @return array{restriccion_id: int, nivel: string, desde: ?string, hasta: ?string, motivo: string}|null */
    public function restriccionVigente(int $usuarioId): ?array;

    /** @return list<int> todas las cuentas con restricción vigente, para filtrar una consulta sin preguntar una por una. */
    public function cuentasRestringidas(): array;

    /**
     * 3 o más puntos firmes en 90 días: solo marca la insignia de cumplimiento bajo. Desde el ADR 0113 no cambia avisos ni
     * orden (conserva el nombre porque otras implementaciones del contrato lo usan).
     */
    public function tienePrioridadBaja(int $usuarioId): bool;

    /**
     * Lo que la cuenta ve de su propia reincidencia (ADR 0058): puntos firmes en 90 días, el nivel que implican y la
     * restricción que un administrador confirmó, si la hay. Es suyo: nunca se muestra el de la contraparte.
     *
     * @return array{puntos_90d: int, nivel: string, restriccion: array{restriccion_id: int, nivel: string, desde: ?string, hasta: ?string, motivo: string}|null}
     */
    public function resumenDeLaCuenta(int $usuarioId): array;
}
