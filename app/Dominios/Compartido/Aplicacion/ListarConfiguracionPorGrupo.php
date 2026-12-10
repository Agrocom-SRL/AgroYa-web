<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Compartido\Infraestructura\Eloquent\Configuracion;

/**
 * Arma el estado de un grupo de `/panel/configuracion` (tarea 78, HU-55) para
 * la vista — el corazón de la tarea: de acá para afuera (el controlador, el
 * Blade) NUNCA circula un valor secreto completo, solo su estado y, como
 * mucho, los últimos 4 caracteres.
 *
 * Para una clave `es_secreto`, "configurada" mira SOLO la fila de
 * `plt_configuraciones` (es lo que se puede editar o borrar acá), y `origen`
 * distingue tres estados: `panel` (fila con valor), `servidor` (sin fila pero
 * el respaldo de `.env`/`config()` tiene valor: el sistema SÍ lo usa; solo se
 * informa el estado, jamás el valor ni sus últimos 4) y `ninguno`. Para una clave NO secreta, en cambio, sí se
 * prellena con el valor EFECTIVO (base o respaldo) porque no hay nada que
 * ocultar y es lo que el dueño espera ver/editar.
 *
 * `enmascarada` es solo presentación (`enmascarar` del catálogo, por defecto igual a
 * `es_secreto`): una clave enmascarada se pinta en un campo password con el estado y
 * los últimos 4. Si además es secreta llega sin su valor; si no lo es (la llave de
 * Google Maps, que el mapa recibe igual) trae el valor guardado, oculto tras el ojo. `formato` (corto|normal|largo) decide el ancho y el
 * control del campo.
 *
 * @phpstan-type FilaConfiguracion array{
 *     clave: string,
 *     descripcion: string,
 *     esSecreto: bool,
 *     configurada: bool,
 *     origen: 'panel'|'servidor'|'ninguno',
 *     ultimos4: ?string,
 *     valorVisible: ?string,
 *     tipo: string,
 *     valorActivado: ?string,
 *     activado: ?bool,
 * }
 */
final class ListarConfiguracionPorGrupo
{
    public function __construct(private readonly LecturaConfiguracion $lectura) {}

    /**
     * @return list<array{clave: string, descripcion: string, esSecreto: bool, enmascarada: bool, formato: string, configurada: bool, origen: string, ultimos4: ?string, valorVisible: ?string, tipo: string, valorActivado: ?string, activado: ?bool}>
     */
    public function ejecutar(string $grupo): array
    {
        $catalogo = collect((array) config('configuracion.claves'))->filter(
            fn (array $meta): bool => $meta['grupo'] === $grupo,
        );

        // `trans('configuracion.claves')` como ARRAY (dos segmentos: archivo +
        // clave), después búsqueda literal adentro — mismo motivo que
        // `ResolutorConfiguracion::respaldo()`: `$clave` ya trae puntos
        // propios (`mapas.google_maps_api_key`) y `__("configuracion.claves.{$clave}")`
        // los leería como más niveles anidados, no como la llave plana que
        // declara `lang/es/configuracion.php`.
        $descripciones = trans('configuracion.claves');

        $filas = Configuracion::query()->whereIn('clave', $catalogo->keys())->get()->keyBy('clave');

        return $catalogo->map(function (array $meta, string $clave) use ($filas, $descripciones): array {
            $fila = $filas->get($clave);
            $esSecreto = (bool) $meta['es_secreto'];
            $descripcion = $descripciones[$clave] ?? $clave;
            $tipo = $meta['tipo'] ?? 'texto';
            $valorActivado = $meta['valor_activado'] ?? null;
            $formato = (string) ($meta['formato'] ?? 'normal');

            if ((bool) ($meta['enmascarar'] ?? $esSecreto)) {
                $configurada = $fila !== null && $fila->valor !== null && trim($fila->valor) !== '';
                // Sin fila con valor, el sistema igual puede usar el respaldo
                // de `.env`/`config()`: solo se informa el ESTADO, nunca el valor.
                $origen = $configurada
                    ? 'panel'
                    : ($this->lectura->valor($clave) !== null ? 'servidor' : 'ninguno');

                return [
                    'clave' => $clave,
                    'descripcion' => $descripcion,
                    'esSecreto' => $esSecreto,
                    'enmascarada' => true,
                    'formato' => $formato,
                    'configurada' => $configurada,
                    'origen' => $origen,
                    'ultimos4' => $configurada && ! ($meta['sin_ultimos4'] ?? false) ? substr((string) $fila->valor, -4) : null,
                    // Enmascarada pero no secreta (la llave de Maps): el campo password trae
                    // su valor guardado en el panel, oculto hasta pulsar el ojo. Un secreto
                    // de verdad nunca viaja al navegador.
                    'valorVisible' => ! $esSecreto && $configurada ? (string) $fila->valor : null,
                    'tipo' => $tipo,
                    'valorActivado' => $valorActivado,
                    'activado' => null,
                ];
            }

            $valorEfectivo = $this->lectura->valor($clave);

            // Sin fila en la base (nunca se tocó este switch): "activado"
            // por defecto — mismo criterio que ya usa `ResolverProveedorMapa`
            // para el efecto real (sin llave, el sistema ya está en Leaflet),
            // pero acá es de presentación: evita que el switch arranque
            // "apagado" mintiendo que el sistema usa Google cuando en
            // realidad cae a Leaflet por falta de llave.
            $activado = $tipo === 'switch'
                ? ($valorEfectivo === null || $valorEfectivo === $valorActivado)
                : null;

            return [
                'clave' => $clave,
                'descripcion' => $descripcion,
                'esSecreto' => false,
                'enmascarada' => false,
                'formato' => $formato,
                'configurada' => $valorEfectivo !== null,
                'origen' => $fila !== null && $fila->valor !== null && trim($fila->valor) !== ''
                    ? 'panel'
                    : ($valorEfectivo !== null ? 'servidor' : 'ninguno'),
                'ultimos4' => null,
                'valorVisible' => $valorEfectivo,
                'tipo' => $tipo,
                'valorActivado' => $valorActivado,
                'activado' => $activado,
            ];
        })->values()->all();
    }
}
