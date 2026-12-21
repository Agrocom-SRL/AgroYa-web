<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;

/**
 * Nadie aprueba lo suyo. Para un proveedor o un operador, `$registradoPor` es la
 * cuenta dueña del sujeto (ADR 0046, punto 20): nadie aprueba su propia cuenta,
 * y el administrador que dio de alta al operador en la oficina sí puede
 * aprobarlo, como al cliente. Para un dron sigue siendo quien lo cargó
 * (`created_by`): el administrador que lo registró no lo aprueba; otra persona
 * con permiso sí. Se puede apagar con `proveedores.separar_funciones` si el
 * dueño decide lo contrario.
 */
final class SeparacionDeFunciones
{
    /** @throws AprobacionPropia si el actor aprueba lo que él mismo registró. */
    public static function exigir(AccionAprobacion $accion, ?int $registradoPor, ?int $actorUsuarioId): void
    {
        if ($accion !== AccionAprobacion::Aprobar || $registradoPor === null || $actorUsuarioId === null) {
            return;
        }

        if (! (bool) config('proveedores.separar_funciones', true)) {
            return;
        }

        if ($registradoPor === $actorUsuarioId) {
            throw AprobacionPropia::nueva();
        }
    }
}
