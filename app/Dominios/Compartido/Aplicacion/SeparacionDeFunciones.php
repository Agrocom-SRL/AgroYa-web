<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;

/**
 * Nadie aprueba su propia cuenta (ADR 0046, punto 20): `$cuentaDuena` es la del
 * proveedor o la del operador. Lo que el administrador cargó en la oficina —la
 * cuenta, sus documentos o su dron— sí lo puede aprobar él mismo (ADR 0103), y el
 * historial lo dice. Se puede apagar con `proveedores.separar_funciones` si el
 * dueño decide lo contrario.
 */
final class SeparacionDeFunciones
{
    /**
     * @param  int|null  $cuentaDuena  La cuenta dueña del sujeto (la del titular o la del operador).
     *
     * @throws AprobacionPropia si el actor es la misma cuenta dueña del sujeto.
     */
    public static function exigir(AccionAprobacion $accion, ?int $cuentaDuena, ?int $actorUsuarioId): void
    {
        if ($accion !== AccionAprobacion::Aprobar || $cuentaDuena === null || $actorUsuarioId === null) {
            return;
        }

        if (! (bool) config('proveedores.separar_funciones', true)) {
            return;
        }

        if ($cuentaDuena === $actorUsuarioId) {
            throw AprobacionPropia::nueva();
        }
    }
}
