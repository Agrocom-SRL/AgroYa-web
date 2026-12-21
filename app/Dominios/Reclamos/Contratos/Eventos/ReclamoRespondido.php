<?php

namespace App\Dominios\Reclamos\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio: soporte escribió en la conversación de un reclamo. Avisa a las partes a las que va el mensaje: a las dos,
 * o solo a la contraparte de quien lo abrió cuando soporte le pide información. DTO de primitivos.
 */
final readonly class ReclamoRespondido implements ShouldDispatchAfterCommit
{
    /** @param  list<int>  $usuariosDestinatarios  cuentas de las partes a las que va el mensaje. */
    public function __construct(
        public int $reclamoId,
        public int $solicitudId,
        public int $mensajeId,
        public array $usuariosDestinatarios,
    ) {}
}
