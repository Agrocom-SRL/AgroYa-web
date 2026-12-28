<?php

namespace App\Dominios\Compartido\Dominio;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;

/**
 * Lo que queda escrito en el historial cuando un administrador aprueba (ADR 0103): nada le impide aprobar, así que se deja dicho
 * qué faltaba, el motivo si lo dio y si él mismo lo había registrado. Es interno del panel: nunca viaja en el aviso ni en la API.
 */
final class ConstanciaDeAprobacion
{
    /** @param  list<string>  $faltaba  en texto. */
    public static function texto(array $faltaba, ?string $motivo, ?int $registradoPor, ?int $actorUsuarioId): ?string
    {
        $motivo = trim((string) $motivo);

        $partes = array_filter([
            $faltaba === [] ? null : Texto::de('aprobacion.constancia.faltaba', ['faltaba' => implode(', ', $faltaba)]),
            $motivo === '' ? null : Texto::de('aprobacion.constancia.motivo', ['motivo' => $motivo]),
            $actorUsuarioId !== null && $registradoPor === $actorUsuarioId ? Texto::de('aprobacion.constancia.propio') : null,
        ]);

        return $partes === [] ? null : implode(' ', $partes);
    }
}
