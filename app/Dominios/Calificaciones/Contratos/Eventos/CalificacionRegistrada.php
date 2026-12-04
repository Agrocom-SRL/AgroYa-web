<?php

namespace App\Dominios\Calificaciones\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio (especificación §7): el cliente calificó al proveedor o al operador,
 * o el proveedor calificó al cliente. Solo avisa al proveedor cuando lo califican
 * a él; el cliente ve las reseñas que recibe en su app (ADR 0051), sin aviso. DTO
 * de primitivos.
 */
final readonly class CalificacionRegistrada implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<int>  $usuariosDestinatarios  cuentas a las que se avisa; vacío si la calificación es al cliente.
     */
    public function __construct(
        public int $calificacionId,
        public int $solicitudId,
        public string $autorRol,
        public string $sujetoTipo,
        public int $sujetoId,
        public ?int $proveedorId,
        public int $estrellas,
        public array $usuariosDestinatarios,
    ) {}
}
