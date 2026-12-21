<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Lo que le toca a la aprobación de un proveedor o de un operador cuando su documentación cambia (ADR 0032, puntos 3
 * y 4): levantar una suspensión que puso el sistema si ya no le falta nada, o suspender cuando un documento aprobado
 * vence. Para cualquier otro `sujetoTipo` (`dron`, de `Flota`; `cliente`, de `Solicitudes`) no hace nada: no es de
 * este módulo. Promovida en la F-A del ADR 0100: antes, `Proveedores\Aplicacion\RevisarDocumento` y
 * `ProcesarVencimientos` llamaban directo a `ResolverAprobacion`; al mudarse esas dos a `Verificacion`, la reacción
 * de la aprobación de proveedor/operador pasa a pedirse por este contrato.
 */
interface ReaccionADocumentoDeSujeto
{
    /**
     * Tras aprobar una versión sin reemplazo: si el sistema había suspendido a este sujeto por falta de documentos y
     * ya no le falta ninguno, lo rehabilita.
     */
    public function alAprobarSinReemplazo(string $sujetoTipo, int $sujetoId): void;

    /**
     * Un documento aprobado y vigente de este sujeto venció: si el sujeto sigue aprobado y `$tipoDocumento` (valor
     * de `TipoDocumento`) es de los que le faltan ahora, lo suspende con el motivo dado (ADR 0032, punto 4).
     *
     * @return bool si lo suspendió.
     */
    public function alVencer(string $sujetoTipo, int $sujetoId, string $tipoDocumento, string $motivo): bool;
}
