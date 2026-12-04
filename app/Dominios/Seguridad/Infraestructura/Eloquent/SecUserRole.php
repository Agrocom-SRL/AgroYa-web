<?php

namespace App\Dominios\Seguridad\Infraestructura\Eloquent;

use App\Dominios\Compartido\Infraestructura\Eloquent\ModeloDominio;
use App\Dominios\Compartido\Infraestructura\Eloquent\RegistraBitacora;

/**
 * Pivote usuario↔rol, modelo Eloquent propio — NO pivote implícito de
 * Laravel (HU-01): revocar un rol es un soft delete de la fila (auditoría
 * de quién lo asignó/revocó), nunca un DELETE. Se navega vía `HasMany`
 * (ver {@see SecUser::asignacionesDeRol()}), no `belongsToMany()->using()`
 * — ver esa nota para el porqué. Modelo normal, sin `AsPivot`: no hace
 * falta, esa relación no se usa acá.
 *
 * Lleva {@see RegistraBitacora} (ADR 0007, invariante 9 de CLAUDE.md): es la
 * asignación de rol a un usuario, con `rol_id` como FK — quién ganó o
 * perdió qué rol y cuándo es, junto con `sec_rol_permisos`, el caso que el
 * propio ADR nombra explícitamente ("empezando por... roles/permisos").
 *
 * @property int $id
 * @property int $usuario_id
 * @property int $rol_id
 */
class SecUserRole extends ModeloDominio
{
    use RegistraBitacora;

    protected $table = 'sec_usuario_roles';

    /** @var list<string> */
    protected $fillable = [
        'usuario_id',
        'rol_id',
    ];
}
