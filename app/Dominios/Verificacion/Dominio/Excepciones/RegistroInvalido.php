<?php

namespace App\Dominios\Verificacion\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * Una operación sobre un documento que el solicitante no puede hacer: un registro ajeno o fuera de estado. Separada
 * de `Proveedores\Dominio\Excepciones\RegistroInvalido` desde la F-A del ADR 0100 (los documentos pasaron a este
 * módulo); las claves de idioma siguen siendo las de `proveedores.*` a propósito, sin cambiar el texto que ve
 * quien usa la API o el panel.
 */
final class RegistroInvalido extends RuntimeException
{
    /** `esAjeno`: el registro existe pero no es de quien pregunta; la API responde 404, nunca 403 (invariante 5). */
    private function __construct(string $mensaje, public readonly bool $esAjeno = false)
    {
        parent::__construct($mensaje);
    }

    public static function sujetoAjeno(): self
    {
        return new self(Texto::de('proveedores.errores.sujeto_ajeno'), true);
    }

    public static function documentoYaRevisado(): self
    {
        return new self(Texto::de('proveedores.errores.documento_ya_revisado'));
    }

    public static function documentoVigenteDeSujetoAprobado(): self
    {
        return new self(Texto::de('proveedores.errores.documento_vigente_de_sujeto_aprobado'));
    }

    public static function documentoVencido(): self
    {
        return new self(Texto::de('proveedores.errores.documento_vencido'));
    }

    public static function limiteDeDocumentos(int $maximo): self
    {
        return new self(Texto::de('proveedores.errores.limite_de_documentos', ['maximo' => $maximo]));
    }

    public static function paginaInexistente(int $paginas): self
    {
        return new self(Texto::de('proveedores.errores.pagina_inexistente', ['paginas' => $paginas]));
    }

    public static function documentoNoSePuedeAnular(): self
    {
        return new self(Texto::de('proveedores.errores.documento_no_se_puede_anular'));
    }

    public static function archivoNoDisponible(): self
    {
        return new self(Texto::de('proveedores.errores.archivo_no_disponible'));
    }

    /** Decisión del dueño (2026-12-22): ya no existe documento con sujeto `proveedor` (toda cuenta de campo es operador). */
    public static function sujetoProveedorObsoleto(): self
    {
        return new self(Texto::de('proveedores.errores.sujeto_proveedor_obsoleto'));
    }
}
