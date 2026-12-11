<?php

namespace App\Dominios\Compartido\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * Un administrador puso la cuenta «en espera» (ADR 0066): el cliente no publica ni republica solicitudes nuevas y el proveedor u operador no
 * recibe ni ofrece sobre solicitudes nuevas. No es un bloqueo: el trabajo en curso, el chat, finalizar, calificar y los reclamos siguen.
 * La API responde `403` con `codigo: cuenta_en_espera`, distinto de `cuenta_no_aprobada` y de `cuenta_restringida`. La decide el servidor.
 */
final class CuentaEnEspera extends RuntimeException
{
    public const CODIGO = 'cuenta_en_espera';

    /** @param  string  $lado  `cliente` (publicar) o `proveedor` (mercado y ofertas): elige el texto. */
    public function __construct(public readonly string $lado, public readonly ?string $desde, public readonly ?string $motivo)
    {
        parent::__construct(Texto::de('aprobacion.errores.cuenta_en_espera_'.$lado));
    }

    /** @return array{message: string, codigo: string, desde: ?string, motivo: ?string} */
    public function cuerpo(): array
    {
        return ['message' => $this->getMessage(), 'codigo' => self::CODIGO, 'desde' => $this->desde, 'motivo' => $this->motivo];
    }
}
