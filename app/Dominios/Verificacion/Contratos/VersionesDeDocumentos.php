<?php

namespace App\Dominios\Verificacion\Contratos;

/**
 * Las versiones de los documentos de un sujeto (ADR 0073), también para otro módulo (el cliente, de `Solicitudes`, ve y
 * retira las suyas por su propia API). Quien llama ya verificó que el solicitante puede gestionar al sujeto.
 *
 * Cada requisito (selfie, cédula anverso, ...) trae su versión vigente (aprobada), el reemplazo pendiente de verificación que
 * no la reemplaza todavía, el último reemplazo rechazado y las acciones que el servidor permite. El servidor decide: la app
 * muestra lo que llega y no replica reglas.
 */
interface VersionesDeDocumentos
{
    /**
     * @return list<array<string, mixed>> un elemento por requisito y página (ver `RequisitoDocumental` en el contrato de la API).
     */
    public function resumen(string $sujetoTipo, int $sujetoId): array;

    /**
     * Retira una versión que nadie revisó todavía. Una versión que pide reemplazar a la vigente se puede retirar siempre; una
     * primera versión, solo mientras la cuenta no está aprobada.
     *
     * @throws DocumentoInvalido si el documento no es del sujeto (`esAjeno`) o ya no se puede anular.
     */
    public function anular(string $sujetoTipo, int $sujetoId, int $documentoId, int $usuarioId): void;
}
