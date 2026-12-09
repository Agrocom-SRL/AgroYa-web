<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Lo que una cuenta de proveedor ve de sí misma en «Mis datos»: su propio registro (titular u operador de una empresa) y el
 * proveedor al que pertenece. Nunca datos de otros operadores.
 */
final readonly class DatosPropiosDelProveedor
{
    /** @param  list<string>  $documentosFaltantes Documentos obligatorios del propio registro sin una foto aprobada y vigente. */
    public function __construct(
        public string $rol,
        public string $tipo,
        public string $razonSocial,
        public ?string $documentoFiscal,
        public string $estado,
        public ?string $motivoEstado,
        public ?string $aprobadoEn,
        public array $documentosFaltantes,
    ) {}
}
