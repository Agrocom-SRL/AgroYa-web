<?php

namespace App\Dominios\Seguridad\Dominio\Excepciones;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use DomainException;

/**
 * Ya hay una cuenta de panel activa con el rol `administrador` (ADR 0046,
 * punto 4; `PermisosReservados::ID_ROL_ADMINISTRADOR`). La usa
 * `php artisan agroya:crear-admin` (tarea de arranque de producción, donde
 * `DatabaseSeeder` no siembra `AdminPlataformaSeeder`): sin el flag `--otro`
 * explícito, el comando no es una puerta trasera para crear administradores
 * por fuera del panel.
 */
final class AdministradorYaExiste extends DomainException
{
    public static function activo(): self
    {
        return new self(Texto::de('seguridad.errores.administrador_ya_existe'));
    }
}
