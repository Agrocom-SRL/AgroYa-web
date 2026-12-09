<?php

namespace App\Dominios\Compartido\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de una solicitud que le importa a una o más cuentas (o a los administradores del panel): la rescisión
 * escalonada, la reprogramación, «Trabajo iniciado» y las restricciones (ADR 0058). Un solo evento genérico lleva el
 * tipo de aviso (valor de `TipoNotificacion`), la clave que lo hace idempotente y los parámetros de su texto; la regla
 * `ReglaAvisoDeCuenta` de `Notificaciones` lo reparte. DTO de primitivos.
 */
final readonly class AvisoDeCuenta implements ShouldDispatchAfterCommit
{
    /**
     * @param  array<string, string|int>  $parametros
     * @param  list<int>  $usuarios
     */
    public function __construct(
        public string $tipo,
        public string $claveEvento,
        public array $parametros,
        public int $solicitudId,
        public array $usuarios,
        public bool $paraAdministradores = false,
    ) {}
}
