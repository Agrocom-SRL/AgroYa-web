<?php

namespace App\Dominios\Seguridad\Contratos;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * La app envió una versión de los términos o de la privacidad que ya no es la vigente (ADR 0046, punto 31): mostró
 * un texto viejo. No se crea nada; la API responde `422 version_legal_desactualizada` con las versiones vigentes para
 * que la app recargue los textos y la persona los acepte de nuevo.
 */
final class VersionLegalDesactualizada extends RuntimeException
{
    /** @param  list<string>  $campos  Los campos del registro cuya versión no es la vigente. */
    public function __construct(
        public readonly array $campos,
        public readonly VersionesLegales $vigentes,
        string $claveDeMensaje = 'seguridad.legal.version_desactualizada',
    ) {
        parent::__construct(Texto::de($claveDeMensaje));
    }

    /**
     * El cuerpo de la respuesta `422`: el formato de validación de siempre, más el código y las versiones vigentes.
     *
     * @return array{message: string, codigo: string, errors: array<string, list<string>>, vigentes: array<string, mixed>}
     */
    public function cuerpo(): array
    {
        return [
            'message' => $this->getMessage(),
            'codigo' => 'version_legal_desactualizada',
            'errors' => array_fill_keys($this->campos, [$this->getMessage()]),
            'vigentes' => $this->vigentes->comoArreglo(),
        ];
    }
}
