<?php

namespace App\Dominios\Seguridad\Contratos;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/** Rechazo de una regla de los contactos de referencia (ADR 0109). */
final class ContactoDeReferenciaRechazado extends RuntimeException
{
    private function __construct(public readonly string $codigo, public readonly int $estado, public readonly string $campo)
    {
        parent::__construct(Texto::de('seguridad.contactos_referencia.'.$codigo));
    }

    public static function limite(): self
    {
        return new self('limite_de_contactos', 422, 'base');
    }

    public static function repetido(): self
    {
        return new self('contacto_repetido', 422, 'telefono');
    }

    public static function inexistente(): self
    {
        return new self('contacto_no_existe', 404, 'base');
    }

    /** @return array<string, mixed> */
    public function cuerpo(): array
    {
        $cuerpo = ['message' => $this->getMessage(), 'codigo' => $this->codigo];

        return $this->estado === 404 ? $cuerpo : [...$cuerpo, 'errors' => [$this->campo => [$this->getMessage()]]];
    }
}
