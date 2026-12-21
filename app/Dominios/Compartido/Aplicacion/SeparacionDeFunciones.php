<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;

/**
 * Nadie aprueba lo suyo. Para un proveedor o un operador, `$cuentaDuena` es la
 * cuenta dueña del sujeto (ADR 0046, punto 20): nadie aprueba su propia cuenta,
 * y el administrador que dio de alta al operador en la oficina sí puede
 * aprobarlo, como al cliente. Para un dron sigue siendo quien lo cargó
 * (`created_by`): el administrador que lo registró no lo aprueba; otra persona
 * con permiso sí. Se puede apagar con `proveedores.separar_funciones` si el
 * dueño decide lo contrario.
 */
final class SeparacionDeFunciones
{
    /**
     * @param  int|null  $cuentaDuena  La cuenta dueña del sujeto (titular o la del operador); para el dron es
     *                                 `created_by`, quien lo cargó.
     * @param  bool  $esDron  Para elegir el texto correcto de {@see AprobacionPropia}: «tu propia cuenta» o «lo
     *                        que registraste tú».
     *
     * @throws AprobacionPropia si el actor es la misma cuenta dueña del sujeto (o quien cargó el dron).
     */
    public static function exigir(AccionAprobacion $accion, ?int $cuentaDuena, ?int $actorUsuarioId, bool $esDron = false): void
    {
        if ($accion !== AccionAprobacion::Aprobar || $cuentaDuena === null || $actorUsuarioId === null) {
            return;
        }

        if (! (bool) config('proveedores.separar_funciones', true)) {
            return;
        }

        if ($cuentaDuena === $actorUsuarioId) {
            throw AprobacionPropia::nueva($esDron);
        }
    }
}
