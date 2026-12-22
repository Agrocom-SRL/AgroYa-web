<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\LecturaAceptacionesDeUsuario;

/**
 * Implementación de {@see LecturaAceptacionesDeUsuario}. Decisión del dueño (2026-12-22): la aceptación de términos y
 * privacidad por cuenta se retiró del sistema (no se exige, no se guarda), así que ya no hay nada que leer. Siempre
 * vacío; se mantiene para que la ficha del panel (ADR 0096 F6) no tenga que cambiar de contrato.
 */
final class ObtenerAceptacionesDeUsuario implements LecturaAceptacionesDeUsuario
{
    public function delUsuario(int $usuarioId): array
    {
        return [];
    }
}
