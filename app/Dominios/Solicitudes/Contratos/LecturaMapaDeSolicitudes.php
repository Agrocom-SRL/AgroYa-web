<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Lo que el mapa general del panel (Inicio › Mapas, ADR 0080) lee: las solicitudes no borrador y las propiedades de
 * todos los clientes que tienen latitud y longitud (ADR 0063). Solo para el panel; nada de esto sale por `/api`.
 */
interface LecturaMapaDeSolicitudes
{
    /**
     * Las solicitudes (todos los estados salvo borrador) con la ubicación de su terreno, de la más reciente a la más
     * antigua, hasta `$limite`. `truncado` dice que había más y quedaron fuera.
     *
     * @return array{puntos: list<array<string, mixed>>, truncado: bool}
     */
    public function solicitudes(int $limite): array;

    /**
     * Las propiedades con coordenadas, con la cantidad de solicitudes publicadas de cada una.
     *
     * @return array{puntos: list<array<string, mixed>>, truncado: bool}
     */
    public function propiedades(int $limite): array;
}
