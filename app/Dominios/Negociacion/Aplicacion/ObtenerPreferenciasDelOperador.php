<?php

namespace App\Dominios\Negociacion\Aplicacion;

use App\Dominios\Negociacion\Contratos\LecturaPreferenciasDelOperador;

/**
 * Implementación de {@see LecturaPreferenciasDelOperador}: delega en {@see PreferenciasDeAviso}, el mismo caso de uso
 * que ve la propia cuenta en `GET /api/preferencias` — la ficha del panel no vuelve a leer `neg_preferencias` por su
 * cuenta ni reinventa el armado de los filtros guardados.
 */
final class ObtenerPreferenciasDelOperador implements LecturaPreferenciasDelOperador
{
    public function __construct(private readonly PreferenciasDeAviso $preferencias) {}

    /**
     * @return array{
     *   nuevas_solicitudes: bool,
     *   hectareas_minimas: ?string,
     *   filtros: array<string, mixed>|null,
     * }
     */
    public function delUsuario(int $usuarioId): array
    {
        $nuevasSolicitudes = $this->preferencias->de($usuarioId)['nuevas_solicitudes'];
        $hectareasMinimas = $nuevasSolicitudes['hectareas_minimas'] ?? null;
        $filtros = array_diff_key($nuevasSolicitudes, ['activo' => true, 'hectareas_minimas' => true]);

        return [
            'nuevas_solicitudes' => (bool) $nuevasSolicitudes['activo'],
            'hectareas_minimas' => $hectareasMinimas === null ? null : (string) $hectareasMinimas,
            'filtros' => $filtros === [] ? null : $filtros,
        ];
    }
}
