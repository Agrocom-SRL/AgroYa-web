<?php

namespace App\Dominios\Notificaciones\Aplicacion;

use App\Dominios\Notificaciones\Contratos\LecturaPreferenciasDeAvisosDeUsuario;

/**
 * Implementación de {@see LecturaPreferenciasDeAvisosDeUsuario}: delega en {@see PreferenciasDeAvisos}, el mismo caso
 * de uso que la app de la cuenta consulta — la ficha del panel no vuelve a leer `ntf_preferencias_avisos` por su
 * cuenta ni inventa otro catálogo de categorías.
 */
final class ObtenerPreferenciasDeAvisosDeUsuario implements LecturaPreferenciasDeAvisosDeUsuario
{
    public function __construct(private readonly PreferenciasDeAvisos $preferencias) {}

    public function delUsuario(int $usuarioId, string $rol): array
    {
        return $this->preferencias->de($usuarioId, $rol);
    }
}
