<?php

namespace App\Dominios\Compartido\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * La cuenta está aprobada pero un administrador confirmó una restricción por rescisiones repetidas (ADR 0057): no puede
 * ofertar ni aceptar (proveedor) ni publicar ni aceptar (cliente) hasta que termine. Los trabajos ya adjudicados siguen.
 * La API responde `403` con `codigo: cuenta_restringida`, distinto de `cuenta_no_aprobada`. La decide el servidor.
 */
final class CuentaRestringida extends RuntimeException
{
    public const CODIGO = 'cuenta_restringida';

    public function __construct(public readonly string $nivel, public readonly ?string $hasta, public readonly string $motivo)
    {
        parent::__construct(Texto::de('aprobacion.errores.cuenta_restringida_'.$nivel));
    }

    /** @return array{message: string, codigo: string, nivel: string, hasta: ?string, motivo: string} */
    public function cuerpo(): array
    {
        return ['message' => $this->getMessage(), 'codigo' => self::CODIGO, 'nivel' => $this->nivel, 'hasta' => $this->hasta, 'motivo' => $this->motivo];
    }
}
