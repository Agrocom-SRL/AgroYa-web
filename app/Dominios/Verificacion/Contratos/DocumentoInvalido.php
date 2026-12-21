<?php

namespace App\Dominios\Verificacion\Contratos;

use RuntimeException;

/**
 * El documento que otro módulo pidió cargar no se puede aceptar (por ejemplo,
 * ya vence en el pasado). Forma parte del contrato {@see CargaDocumentos} para
 * que quien carga lo capture sin conocer el dominio de Proveedores.
 */
final class DocumentoInvalido extends RuntimeException
{
    /** `esAjeno`: el documento no es de quien pregunta; la API responde 404 (invariante 5). */
    public function __construct(string $mensaje, public readonly string $campo = 'vence_en', public readonly bool $esAjeno = false)
    {
        parent::__construct($mensaje);
    }
}
