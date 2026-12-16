<?php

namespace App\Dominios\Seguridad\Aplicacion;

/**
 * Interruptor del acceso por celular con código de un solo uso (ADR 0086).
 *
 * Lee `verificacion.celular.activo` (variable `VERIFICACION_CELULAR_ACTIVO`, apagada por defecto). Con el
 * interruptor apagado el registro y el ingreso siguen como hoy; las rutas y casos de uso nuevos preguntan aquí.
 */
final class AccesoPorCelularActivo
{
    public function activo(): bool
    {
        return (bool) config('verificacion.celular.activo', false);
    }
}
