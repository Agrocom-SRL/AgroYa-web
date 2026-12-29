<?php

namespace App\Dominios\Seguridad\Contratos\Eventos;

/** Una eliminación vencida no se pudo ejecutar; se reintenta al día siguiente. No lleva datos personales. */
final readonly class EliminacionDeCuentaFallida
{
    public function __construct(public int $eliminacionId) {}
}
