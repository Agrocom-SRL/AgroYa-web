<?php

namespace App\Dominios\Verificacion\Contratos;

/** Estado documental de un sujeto, para quien lo aprueba desde otro módulo (el dron, en `Flota`). */
interface VerificacionDocumental
{
    /**
     * Documentos obligatorios que no tienen uno aprobado y vigente hoy.
     *
     * @return list<string> valores de `TipoDocumento`
     */
    public function faltantes(string $sujetoTipo, int $sujetoId): array;

    /**
     * Lo que la persona todavía tiene que subir: los obligatorios sin documento aprobado y vigente que tampoco esperan revisión.
     * Cuando está vacío no le queda nada por hacer (lo demás es de quien revisa); es lo que corta el recordatorio de documentos.
     *
     * @return list<string> valores de `TipoDocumento`
     */
    public function sinSubir(string $sujetoTipo, int $sujetoId): array;

    /**
     * Aprueba los documentos en revisión de la persona (el sujeto y sus equivalentes, ADR 0096 punto 2): es
     * la cascada de aprobar al proveedor o al operador (decisión del dueño, 2026-12-21), para que el chequeo
     * de {@see faltantes()} que sigue ya los cuente. No reacciona hacia ningún otro módulo ni dispara nada
     * más: eso es cosa de quien aprueba al sujeto, no de esta aprobación en cascada.
     */
    public function aprobarEnRevision(string $sujetoTipo, int $sujetoId, int $actorUsuarioId): void;
}
