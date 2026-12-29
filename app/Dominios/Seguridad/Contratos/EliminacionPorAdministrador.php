<?php

namespace App\Dominios\Seguridad\Contratos;

/** Eliminar desde el panel una cuenta de las apps, con la misma anonimización del pedido propio (ADR 0116). No veta. */
interface EliminacionPorAdministrador
{
    /** @return list<string> códigos de lo que hoy impide eliminarla (trabajo en marcha, reclamo abierto). */
    public function impedimentos(int $usuarioId): array;

    public function eliminar(int $usuarioId): void;

    /** Si el actor del panel y la cuenta son la misma persona, o la cuenta no es de las apps. */
    public function esPropiaODelPanel(int $usuarioId, int $actorUsuarioId): bool;

    /** Bloquea la cuenta hasta el fin de la transacción: los impedimentos se miran con ella tomada. */
    public function bloquear(int $usuarioId): void;

    public function eliminada(int $usuarioId): bool;
}
