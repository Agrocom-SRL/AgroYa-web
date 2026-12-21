<?php

namespace App\Dominios\Verificacion\Contratos;

/**
 * Arma la forma canónica de `GET /api/verificacion` (ADR 0100, punto C.8) para cualquier sujeto, también para
 * quien llama desde otro módulo (`Solicitudes`, cuyas rutas viejas `PUT /api/verificacion/selfie` y `/documento`
 * siguen respondiendo la misma forma, ADR 0100 punto E.1). Compone lo que ya exponen {@see VerificacionDocumental},
 * {@see VersionesDeDocumentos} y {@see LecturaDocumentos}; no resuelve el sujeto ni decide nada de la cuenta —
 * eso lo hace quien llama con su propia ficha (invariante 5 de CLAUDE.md: el alcance nunca lo decide este contrato).
 */
interface EstadoDeSujeto
{
    /**
     * @param  string  $sujetoTipo  `cliente`, `proveedor` u `operador`.
     * @param  string  $estado  Valor de `EstadoAprobacion` (`pendiente`, `aprobado`, `suspendido`, `rechazado`, `baja`).
     * @param  ?string  $motivoEstado  Motivo crudo de la ficha (con cualquier estado que no sea `aprobado` ni `pendiente`); se
     *                                 acota a `motivo_rechazo` (solo con `rechazado`) adentro.
     * @param  bool  $verificadaPorOficina  Si la oficina comprobó la identidad en persona y aprobó sin todos los documentos; se
     *                                      acota a cuando todavía falten adentro.
     * @param  bool  $trasSubir  `true` cuando es la respuesta inmediata de una subida (ADR 0066: puede responder el
     *                           `siguiente_paso` terminal `inicio`); `false` para un `GET` (nunca `inicio`).
     * @return array{estado: string, motivo_rechazo: ?string, siguiente_paso: string, documentos_faltantes: list<string>, verificada_por_oficina: bool, requisitos: list<array<string, mixed>>, documentos: list<array{id: int, tipo: string, estado: string, motivo_rechazo: ?string, subido_en: string, url_miniatura: ?string, url_media: ?string}>}
     */
    public function describir(string $sujetoTipo, int $sujetoId, string $estado, ?string $motivoEstado, bool $verificadaPorOficina, bool $trasSubir = false): array;
}
