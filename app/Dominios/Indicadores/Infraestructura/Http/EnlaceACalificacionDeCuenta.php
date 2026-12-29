<?php

namespace App\Dominios\Indicadores\Infraestructura\Http;

use App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion;
use App\Dominios\Indicadores\Contratos\DirectorioDeSujetos;
use App\Dominios\Indicadores\Contratos\EnlaceACalificacion;
use App\Dominios\Seguridad\Contratos\ActividadDeCuentas;
use Illuminate\Http\Request;

final class EnlaceACalificacionDeCuenta implements EnlaceACalificacion
{
    /** @param  iterable<DirectorioDeSujetos>  $directorios */
    public function __construct(
        private readonly Pestanas $pestanas,
        private readonly ActividadDeCuentas $actividad,
        private readonly iterable $directorios,
    ) {}

    public function para(Request $request, string $tipo, array $usuarioIds, string $origen): array
    {
        // La gestión de cuentas no depende del indicador: si algo falla, se queda sin enlace.
        return rescue(fn (): array => $this->enlaces($request, $tipo, $usuarioIds, $origen), []);
    }

    /**
     * @param  list<?int>  $usuarioIds
     * @return array<int, string>
     */
    private function enlaces(Request $request, string $tipo, array $usuarioIds, string $origen): array
    {
        // Las mismas condiciones con las que la página responde: así no hay enlace que dé 403 ni 404.
        $ids = array_values(array_unique(array_filter($usuarioIds)));

        if ($ids === [] || ! in_array($tipo, $this->pestanas->tipos($request), true)) {
            return [];
        }

        $urls = [];
        foreach ($this->directorios as $directorio) {
            if ($directorio->tipo() !== $tipo) {
                continue;
            }

            foreach (array_diff(array_keys($directorio->fichas($ids)), $this->actividad->idsSinIndicador()) as $id) {
                $urls[$id] = route('panel.calificaciones.usuarios.show', [
                    'usuario' => $id,
                    'volver_a' => $request->fullUrlWithQuery(['volver_a' => null, 'volver_texto' => null, 'volver_p' => null]),
                    'volver_texto' => $origen,
                    'volver_p' => RecordarOrigenNavegacion::profundidad(),
                ]);
            }
        }

        return $urls;
    }
}
