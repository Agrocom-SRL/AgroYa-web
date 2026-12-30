<?php

namespace App\Dominios\Indicadores\Contratos;

/** Los nombres de los niveles, para que la interfaz pinte cada uno. */
final class NivelesDelIndicador
{
    public const TODOS = ['vetado', 'bloquear', 'observacion', 'atencion', 'leve', 'activo', 'nuevo', 'poco_uso', 'uso_escaso', 'sin_actividad'];
}
