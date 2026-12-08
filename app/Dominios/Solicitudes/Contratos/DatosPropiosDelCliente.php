<?php

namespace App\Dominios\Solicitudes\Contratos;

/** Lo que el cliente ve de su propia ficha en «Mis datos»: nada de otras cuentas ni de imágenes de verificación. */
final readonly class DatosPropiosDelCliente
{
    /** @param  list<string>  $documentosFaltantes Tipos de la verificación de identidad sin una foto aprobada. */
    public function __construct(
        public string $tipo,
        public string $razonSocial,
        public ?string $documentoFiscal,
        public string $estado,
        public ?string $motivoEstado,
        public ?string $aprobadoEn,
        public array $documentosFaltantes,
        public bool $verificadaPorOficina,
    ) {}
}
