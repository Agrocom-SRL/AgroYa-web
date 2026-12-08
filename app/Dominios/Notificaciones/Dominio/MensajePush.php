<?php

namespace App\Dominios\Notificaciones\Dominio;

/**
 * Lo que sale hacia el sistema operativo (ADR 0059). Carga mínima: título y cuerpo cortos y el `data` que la app
 * usa para enrutar el toque; nunca ubicación, teléfono, documento ni datos del cliente.
 */
final readonly class MensajePush
{
    /** @param  array<string, string>  $datos  FCM solo admite cadenas */
    public function __construct(
        public string $titulo,
        public string $cuerpo,
        public CanalPush $canal,
        public array $datos,
    ) {}
}
