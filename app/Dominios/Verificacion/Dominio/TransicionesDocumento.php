<?php

namespace App\Dominios\Verificacion\Dominio;

/**
 * Tabla de transiciones permitidas del estado de un documento (invariante 7 de
 * CLAUDE.md; especificación del marketplace §4.3): `en_revision` lo resuelve un
 * administrador (`aprobado` o `rechazado`); un documento aprobado puede
 * `vencer` por el proceso diario o `archivarse` cuando una versión nueva aprobada lo reemplaza; una versión
 * sin revisar puede `anularse` (la retira su dueño o la reemplaza otra). `rechazado`, `vencido`, `anulado` y
 * `archivado` son terminales (se corrigen cargando un documento nuevo, nunca reescribiendo el anterior).
 * Pura, sin Eloquent ni base.
 */
final class TransicionesDocumento
{
    /** @var array<string, list<EstadoDocumento>> */
    private const array PERMITIDAS = [
        'en_revision' => [EstadoDocumento::Aprobado, EstadoDocumento::Rechazado, EstadoDocumento::Vencido, EstadoDocumento::Anulado],
        'aprobado' => [EstadoDocumento::Vencido, EstadoDocumento::Archivado],
        'rechazado' => [],
        'vencido' => [],
        'anulado' => [],
        'archivado' => [],
    ];

    /** «Aprobar todo» (ADR 0103) puede aprobar el último documento rechazado: su confirmación lo lista. Fuera de ahí, `rechazado` es terminal. */
    public static function aprobableEnTotal(EstadoDocumento $desde): bool
    {
        return $desde === EstadoDocumento::Rechazado;
    }

    public static function permitida(EstadoDocumento $desde, EstadoDocumento $hacia): bool
    {
        return in_array($hacia, self::PERMITIDAS[$desde->value], true);
    }
}
