<?php

namespace App\Dominios\Compartido\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de la cuenta de un cliente, operador o proveedor que no nace de una solicitud: ponerla o sacarla de «en espera» y el recordatorio
 * de documentos pendientes (ADR 0066), o el cambio automático de su dron principal (ADR 0105). Lleva el tipo de aviso (valor de `TipoNotificacion`), la clave que lo hace idempotente, los
 * parámetros de su texto y el recurso (`cliente`, `operador`, `proveedor` o `dron`) al que lleva el aviso; `ReglaAvisoDeSujeto` de
 * `Notificaciones` lo reparte. DTO de primitivos.
 */
final readonly class AvisoDeSujeto implements ShouldDispatchAfterCommit
{
    /**
     * @param  array<string, string|int>  $parametros
     * @param  list<int>  $usuarios
     */
    public function __construct(
        public string $tipo,
        public string $claveEvento,
        public array $parametros,
        public string $sujetoTipo,
        public int $sujetoId,
        public array $usuarios,
    ) {}
}
