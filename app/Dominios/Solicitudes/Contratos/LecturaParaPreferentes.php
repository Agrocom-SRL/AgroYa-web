<?php

namespace App\Dominios\Solicitudes\Contratos;

use DateTimeInterface;

/** Lo que el panel necesita para configurar las solicitudes preferentes y medir su efecto (ADR 0120). Solo lectura. */
interface LecturaParaPreferentes
{
    /** @return list<string> Los valores posibles de la limpieza del terreno. */
    public function limpiezas(): array;

    /**
     * Las solicitudes publicadas desde esa fecha, sin las urgentes, con los cuatro datos que mira la regla.
     *
     * @return iterable<array{hectareas: ?string, limpieza: ?string, cultivo: ?string, provincia: ?string}>
     */
    public function publicadasDesde(DateTimeInterface $desde): iterable;
}
