<?php

namespace App\Dominios\Personal\Dominio;

/**
 * Clasificación operativa única de una persona de campo (espec §4.2;
 * `per_personas.rol`, CHECK en la migración). NO confundir con `sec_roles`:
 * este enum es un atributo descriptivo de la persona, no gobierna permisos
 * ni admite más de un valor — el multi-rol de acceso vive en `sec_usuario_roles`
 * (HU-01, diseño `modulos-roles` §5).
 */
enum RolOperativoPersona: string
{
    case Operador = 'operador';
    case Auxiliar = 'auxiliar';
    case JefeCampo = 'jefe_campo';
    case EncargadoOperaciones = 'encargado_operaciones';
    case Dueno = 'dueno';
}
