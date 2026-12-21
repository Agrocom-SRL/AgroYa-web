<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Lo que Calificaciones aporta cuando la persona se arrepiente de eliminar su cuenta dentro de la gracia (ADR 0047 y 0099
 * §D): las penalizaciones provisionales por «Dar de baja todos mis trabajos» (causa `baja_de_la_cuenta`) quedan firmes,
 * porque la cuenta sigue operando. Si en vez de arrepentirse la eliminación se ejecuta, se descartan: lo resuelve
 * {@see ParticipanteDeEliminacion::anonimizar()} de Calificaciones, no este contrato.
 */
interface ConfirmacionDePenalizacionesPorEliminacion
{
    public function confirmarPorConservarLaCuenta(int $usuarioId): void;
}
