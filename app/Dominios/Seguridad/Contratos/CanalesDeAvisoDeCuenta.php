<?php

namespace App\Dominios\Seguridad\Contratos;

/**
 * Frontera de `Seguridad` hacia `Notificaciones`: los canales del aviso (sonido y vibración) que la cuenta guardó en el
 * servidor junto con el tema de la app (ADR 0099 punto 5 bis, decisión del dueño noche del 2026-12-21). `ArmarPush` los lee
 * para no sumar sonido ni vibración a un push cuando la cuenta los apagó. Sin nada guardado, los dos valen `true`.
 */
interface CanalesDeAvisoDeCuenta
{
    /** @return array{sonido: bool, vibracion: bool} */
    public function canales(int $usuarioId): array;
}
