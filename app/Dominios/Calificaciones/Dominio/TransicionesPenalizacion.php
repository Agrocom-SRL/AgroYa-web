<?php

namespace App\Dominios\Calificaciones\Dominio;

/**
 * Estados de una penalización por rescisión y lo que se puede decidir sobre una `provisional` (invariante 7 de CLAUDE.md,
 * ADR 0058). Nace `firme` (causa propia, o tramo de gracia) o `provisional` (fuerza mayor o incumplimiento de la contraparte);
 * la fila no se edita (un solo escritor por registro): la decisión del administrador vive en su propia resolución y
 * `Penalizacion::estadoEfectivo()` la combina. Solo una `provisional` admite resolución: `confirmada` (pasa a firme),
 * `exonerada` (deja de contar) o `trasladada` (se exonera y la contraparte recibe una firme, solo si la causa fue el
 * incumplimiento de la contraparte). Pura, sin Eloquent ni base.
 */
final class TransicionesPenalizacion
{
    public const string FIRME = 'firme';

    public const string PROVISIONAL = 'provisional';

    /** @var list<string> */
    public const array DECISIONES = ['exonerada', 'confirmada', 'trasladada'];

    public static function esInicial(string $estado): bool
    {
        return in_array($estado, [self::FIRME, self::PROVISIONAL], true);
    }

    public static function admiteResolucion(string $estado): bool
    {
        return $estado === self::PROVISIONAL;
    }

    public static function decisionValida(string $decision): bool
    {
        return in_array($decision, self::DECISIONES, true);
    }
}
