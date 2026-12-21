<?php

namespace App\Dominios\Verificacion\Contratos;

use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;

/**
 * Carga de documentos de un sujeto, también para los de otro módulo (el dron
 * es de `Flota`, pero sus documentos viven en `ver_documentos`). Quien llama
 * ya verificó que el solicitante puede gestionar al sujeto.
 */
interface CargaDocumentos
{
    /**
     * @param  string  $sujetoTipo  `proveedor`, `operador` o `dron`.
     * @param  string  $tipo  Valor de `TipoDocumento`.
     * @param  string|null  $venceEn  Fecha `Y-m-d`; `null` si el documento no vence. Se ignora (no se graba) para un `$tipo`
     *                                cuyo `TipoDocumento::vence()` sea falso — hoy ningún tipo de este catálogo vence (ADR 0100, punto 15).
     * @return int Id del documento, que queda `en_revision`.
     *
     * @throws DocumentoInvalido si el documento no se puede aceptar (por ejemplo, ya venció).
     */
    public function cargar(string $sujetoTipo, int $sujetoId, string $tipo, UploadedFile $archivo, ?string $venceEn, int $usuarioId): int;

    /**
     * Carga la selfie o un lado de la cédula de la verificación de identidad de un sujeto: cliente, proveedor u
     * operador (ADR 0100, F-C; antes de esa fase solo la usaba el cliente, de `Solicitudes`). Lo que ese tipo
     * tenía todavía `en_revision` se reemplaza (su archivo se borra); lo ya aprobado o rechazado no se reescribe.
     *
     * @param  string  $sujetoTipo  `cliente`, `proveedor` u `operador`.
     * @param  string  $tipo  `selfie`, `cedula_anverso` o `cedula_reverso`.
     * @param  CarbonInterface|null  $capturadaEn  Cuándo se tomó la foto con la cámara; solo la selfie.
     * @return int Id del documento, que queda `en_revision`.
     *
     * @throws DocumentoInvalido si ese tipo ya está aprobado o no se pudo guardar el archivo.
     */
    public function cargarVerificacion(string $sujetoTipo, int $sujetoId, string $tipo, UploadedFile $archivo, ?CarbonInterface $capturadaEn, int $usuarioId): int;
}
