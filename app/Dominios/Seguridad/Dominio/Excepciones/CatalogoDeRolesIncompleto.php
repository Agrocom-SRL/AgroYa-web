<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use RuntimeException;

/**
 * El catálogo de roles (`SeguridadSeeder`, parte de `CatalogoSeeder` — corre
 * en todos los entornos) todavía no sembró el rol que se pide. En la
 * práctica solo puede pasar si `php artisan db:seed` no corrió todavía: no
 * es una regla de negocio del usuario, es una guarda de que el comando no
 * intente asignar un rol que no existe.
 */
final class CatalogoDeRolesIncompleto extends RuntimeException
{
    public static function faltaRol(string $nombreRol): self
    {
        return new self(Texto::de('seguridad.errores.catalogo_de_roles_incompleto', ['rol' => $nombreRol]));
    }
}
