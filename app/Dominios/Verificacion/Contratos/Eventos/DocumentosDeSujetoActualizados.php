<?php

namespace App\Dominios\Verificacion\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio: una cuenta de app (cliente, proveedor u operador) terminó de subir una foto de su
 * verificación de identidad (ADR 0100, punto D.14). Nunca se dispara para `TipoSujeto::Dron`: el dron no
 * tiene cuenta de app a la que reenviar.
 *
 * No dice si al sujeto ya no le falta nada por subir: eso lo decide, por contrato ({@see
 * \App\Dominios\Verificacion\Contratos\VerificacionDocumental}), cada módulo dueño de la cuenta (`Solicitudes`
 * para el cliente, `Proveedores` para el proveedor y el operador), que reenvía a revisión solo si la cuenta
 * está `rechazada` y ya tiene todo lo obligatorio aprobado o en revisión — la misma regla que ya aplicaba el
 * cliente antes de esta fase, ahora disparada por este evento en vez de por una llamada directa.
 */
final readonly class DocumentosDeSujetoActualizados implements ShouldDispatchAfterCommit
{
    public function __construct(
        public string $sujetoTipo,
        public int $sujetoId,
        public int $actorUsuarioId,
    ) {}
}
