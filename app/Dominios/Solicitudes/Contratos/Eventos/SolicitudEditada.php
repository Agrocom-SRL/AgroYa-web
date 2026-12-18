<?php

namespace App\Dominios\Solicitudes\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio (ADR 0065): el cliente editó una solicitud que está en el mercado (`abierta` o `con_ofertas`). DTO de primitivos.
 *
 * `sustancial` dice si el cambio es de fondo; en ese caso sus ofertas vigentes ya se cerraron en la misma transacción y
 * `proveedoresCerradosIds` son los proveedores a los que se les cerró una. `huella` identifica esta edición (la usa la clave idempotente de los avisos).
 * `antes` y `despues` traen lo que miran los filtros de aviso del operador (`hectareas`, `departamento_codigo`,
 * `tipo_aplicacion`), para avisar de «nueva solicitud» solo a quien ahora coincide y antes no. `proveedorExcluidoId` es el proveedor
 * que rescindió la solicitud de la que esta es una republicación (ADR 0064): como al publicar, no recibe ese aviso.
 */
final readonly class SolicitudEditada implements ShouldDispatchAfterCommit
{
    /**
     * @param  list<string>  $camposCambiados
     * @param  list<int>  $proveedoresCerradosIds
     * @param  array{hectareas: string, departamento_codigo: ?string, tipo_aplicacion: string, amplia_a_otros_departamentos?: bool}  $antes
     * @param  array{hectareas: string, departamento_codigo: ?string, tipo_aplicacion: string, amplia_a_otros_departamentos?: bool}  $despues
     */
    public function __construct(
        public int $solicitudId,
        public array $camposCambiados,
        public bool $sustancial,
        public string $huella,
        public int $clienteUsuarioId,
        public string $precioHa,
        public array $antes,
        public array $despues,
        public array $proveedoresCerradosIds = [],
        public ?int $proveedorExcluidoId = null,
    ) {}
}
