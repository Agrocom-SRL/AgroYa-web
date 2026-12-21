<?php

namespace App\Dominios\Compartido\Dominio;

/**
 * Formatos y tamaño de los archivos de identidad (selfie, cédula, documento de la verificación): una sola fuente
 * (`config/proveedores.php`) para las validaciones de la app y del panel y para lo que las apps leen en
 * `GET /api/medios/limites`. La selfie es solo imagen; el resto de documentos admite además PDF (ADR 0070).
 *
 * La extensión que valida Laravel con `mimes` sale del CONTENIDO del archivo (finfo), no del nombre que trae.
 */
final class FormatosDeDocumento
{
    /** @return list<string> */
    public static function imagenes(): array
    {
        return array_values((array) config('proveedores.imagen_extensiones'));
    }

    /** @return list<string> imágenes y PDF. */
    public static function documentos(): array
    {
        return array_values((array) config('proveedores.documento_extensiones'));
    }

    /** @return list<string> las extensiones que admite ese tipo: la selfie solo imagen. */
    public static function de(?string $tipo): array
    {
        return $tipo === TipoDocumento::Selfie->value ? self::imagenes() : self::documentos();
    }

    /**
     * Reglas de un archivo de identidad subido.
     *
     * @return list<string>
     */
    public static function reglas(bool $soloImagen): array
    {
        $extensiones = $soloImagen ? self::imagenes() : self::documentos();

        // `mimes` por contenido; `heif` y `heic` comparten familia y finfo puede nombrar a cualquiera de las dos.
        return ['file', 'mimes:'.implode(',', $extensiones), 'max:'.self::maxKb()];
    }

    /**
     * Reglas de una foto del dron o del terreno: los mismos formatos de imagen y el mismo tope que los documentos de
     * identidad (ADR 0070, enmienda del 2026-12-18), sin PDF.
     *
     * @return list<string>
     */
    public static function reglasDeFoto(): array
    {
        return self::reglas(soloImagen: true);
    }

    public static function maxKb(): int
    {
        return max(1, (int) config('proveedores.documento_max_kb'));
    }
}
