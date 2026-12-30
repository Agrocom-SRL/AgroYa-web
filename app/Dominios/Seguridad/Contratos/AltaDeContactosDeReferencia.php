<?php

namespace App\Dominios\Seguridad\Contratos;

/** El alta manual del panel carga contactos de referencia junto con la cuenta (ADR 0109). */
interface AltaDeContactosDeReferencia
{
    /**
     * @param  array{nombre: string, telefono: string}  $datos
     *
     * @throws ContactoDeReferenciaRechazado si hay más de cinco o un número repetido.
     */
    public function agregar(int $usuarioId, array $datos): mixed;
}
