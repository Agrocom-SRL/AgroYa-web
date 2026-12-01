<?php

namespace App\Dominios\Compartido\Dominio;

/** Catálogo de documentos de la política de verificación (ADR 0053: solo cédula de identidad y licencia de conducir, ambas como fotos). */
enum TipoDocumento: string
{
    /** Cédula de identidad (carnet): obligatoria. */
    case CedulaIdentidad = 'cedula_identidad';
    /** Licencia de conducir: opcional. */
    case LicenciaConducir = 'licencia_conducir';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(static fn (self $tipo): string => $tipo->value, self::cases());
    }
}
