<?php

namespace App\Dominios\Compartido\Dominio;

/**
 * Catálogo de documentos de respaldo del proveedor y del operador (ADR 0054, que sustituye al 0053 en esto):
 * tres fotos obligatorias. No es la verificación de identidad de la cuenta (ADR 0046): cada cuenta sube además
 * su propia selfie y su documento allí, y no se reutilizan.
 */
enum TipoDocumento: string
{
    /** Selfie del operador, tomada con la cámara de la app (la app no ofrece galería; el servidor no puede probarlo). */
    case Selfie = 'selfie';
    /** Cédula de identidad, anverso. */
    case CedulaAnverso = 'cedula_anverso';
    /** Cédula de identidad, reverso. */
    case CedulaReverso = 'cedula_reverso';
    /** Documento de identidad del cliente: carnet, licencia de conducir o pasaporte, en una sola foto tomada con la cámara. */
    case DocumentoIdentidad = 'documento_identidad';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(static fn (self $tipo): string => $tipo->value, self::cases());
    }
}
