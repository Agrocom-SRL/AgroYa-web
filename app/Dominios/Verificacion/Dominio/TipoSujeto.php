<?php

namespace App\Dominios\Verificacion\Dominio;

/**
 * Sujeto al que pertenece un documento y que pasa por el ciclo de aprobación
 * (especificación §4.3). `dron` pertenece al módulo Flota, pero sus documentos
 * viven en `ver_documentos`.
 */
enum TipoSujeto: string
{
    case Proveedor = 'proveedor';
    case Operador = 'operador';
    case Dron = 'dron';
    /** El cliente: solo su verificación de identidad (selfie y documento) vive en `ver_documentos` (ADR 0046). */
    case Cliente = 'cliente';
}
