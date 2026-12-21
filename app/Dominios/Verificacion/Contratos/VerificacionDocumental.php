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
}
