<?php

namespace App\Dominios\Notificaciones\Contratos;

/**
 * Frontera de `Notificaciones` hacia otros módulos para el interruptor de una categoría de aviso (ADR 0072): la negociación
 * lo usa para que el viejo `nuevas_solicitudes.activo` de sus preferencias sea el mismo valor que el de la categoría nueva.
 * El parámetro es siempre la cuenta autenticada.
 */
interface PreferenciasDeCategorias
{
    /** ¿La categoría (`nuevas_solicitudes`, `mensajes`…) está encendida para la cuenta? Sin preferencia guardada, sí. */
    public function categoriaEncendida(int $usuarioId, string $categoria): bool;

    /** Enciende o apaga una categoría de la cuenta; lo demás de sus preferencias no cambia. */
    public function fijarCategoria(int $usuarioId, string $categoria, bool $encendida): void;

    /**
     * El horario de silencio de la cuenta, en la zona de negocio (ADR 0099, B): `desde` y `hasta` son `HH:MM`; cruza la medianoche si `desde` es mayor.
     *
     * @return array{activo: bool, desde: string, hasta: string, zona: string}
     */
    public function silencio(int $usuarioId): array;
}
