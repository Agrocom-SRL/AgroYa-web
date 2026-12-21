<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * Algo impide eliminar la cuenta ahora (ADR 0047 punto 3, ADR 0099 §D): `409 eliminacion_bloqueada` con la lista de
 * `pendientes`, cada uno con su `motivo` y la `accion` que lo resuelve (la pantalla de bloqueo es esa lista, no solo un
 * aviso).
 */
final class EliminacionBloqueada extends RuntimeException
{
    /** @param  list<array{motivo: string, accion: string}>  $pendientes */
    public function __construct(public readonly array $pendientes)
    {
        parent::__construct(Texto::de('seguridad.eliminacion.bloqueada'));
    }

    /** @return array{message: string, codigo: string, pendientes: list<array{motivo: string, accion: string}>} */
    public function cuerpo(): array
    {
        return ['message' => $this->getMessage(), 'codigo' => 'eliminacion_bloqueada', 'pendientes' => $this->pendientes];
    }
}
