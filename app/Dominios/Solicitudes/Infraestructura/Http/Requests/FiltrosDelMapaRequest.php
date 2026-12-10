<?php

namespace App\Dominios\Solicitudes\Infraestructura\Http\Requests;

use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Solicitudes\Contratos\FiltroDelMapa;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Dominio\GrupoDelMapa;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query string de `GET /panel/mapa/datos`. Verifica el permiso ANTES de validar, para que quien no puede ver solicitudes
 * reciba 403 y no un 422 que le cuente qué filtros existen.
 */
final class FiltrosDelMapaRequest extends FormRequest
{
    public const PERMISO = 'solicitudes.solicitud.ver';

    public function authorize(): bool
    {
        return app(AutorizacionPanelWeb::class)->tienePermiso($this, self::PERMISO);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $ubicaciones = app(LecturaUbicaciones::class);

        return [
            'grupos' => ['nullable', 'array'],
            'grupos.*' => ['string', Rule::in(array_column(GrupoDelMapa::cases(), 'value'))],
            'departamento_codigo' => ['nullable', 'string', 'size:2', function (string $atributo, mixed $valor, Closure $falla) use ($ubicaciones): void {
                if ($ubicaciones->nombreDeDepartamento((string) $valor) === null) {
                    $falla(__('solicitudes.mapa.error_departamento'));
                }
            }],
            'provincia_codigo' => ['nullable', 'string', 'max:4', function (string $atributo, mixed $valor, Closure $falla) use ($ubicaciones): void {
                $departamento = $this->input('departamento_codigo');
                $valida = $ubicaciones->nombreDeProvincia((string) $valor) !== null
                    && (! is_string($departamento) || $departamento === '' || $ubicaciones->provinciaEsDelDepartamento($departamento, (string) $valor));

                if (! $valida) {
                    $falla(__('solicitudes.mapa.error_provincia'));
                }
            }],
            'municipio' => ['nullable', 'string', 'max:120'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'bbox' => ['nullable', 'string', function (string $atributo, mixed $valor, Closure $falla): void {
                if (self::partirBbox((string) $valor) === null) {
                    $falla(__('solicitudes.mapa.error_bbox'));
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'grupos.*.in' => __('solicitudes.mapa.error_grupo'),
            'desde.date_format' => __('solicitudes.mapa.error_fecha'),
            'hasta.date_format' => __('solicitudes.mapa.error_fecha'),
            'hasta.after_or_equal' => __('solicitudes.mapa.error_rango_fechas'),
        ];
    }

    public function filtro(): FiltroDelMapa
    {
        $grupos = $this->has('grupos')
            ? array_map(static fn (string $valor): GrupoDelMapa => GrupoDelMapa::from($valor), array_values(array_unique((array) $this->input('grupos', []))))
            : GrupoDelMapa::porDefecto();

        return new FiltroDelMapa(
            grupos: $grupos,
            departamentoCodigo: $this->texto('departamento_codigo'),
            provinciaCodigo: $this->texto('provincia_codigo'),
            municipio: $this->texto('municipio'),
            desde: $this->texto('desde'),
            hasta: $this->texto('hasta'),
            bbox: self::partirBbox((string) $this->input('bbox', '')),
        );
    }

    /**
     * `minLng,minLat,maxLng,maxLat`: cuatro números, latitud entre -90 y 90, longitud entre -180 y 180 y el mínimo no
     * mayor que el máximo. `null` si no cumple (o si viene vacío).
     *
     * @return array{minLng: float, minLat: float, maxLng: float, maxLat: float}|null
     */
    public static function partirBbox(string $texto): ?array
    {
        $partes = explode(',', trim($texto));

        if (count($partes) !== 4 || array_filter($partes, static fn (string $parte): bool => ! is_numeric(trim($parte))) !== []) {
            return null;
        }

        [$minLng, $minLat, $maxLng, $maxLat] = array_map(static fn (string $parte): float => (float) trim($parte), $partes);

        if (abs($minLat) > 90 || abs($maxLat) > 90 || abs($minLng) > 180 || abs($maxLng) > 180 || $minLat > $maxLat || $minLng > $maxLng) {
            return null;
        }

        return ['minLng' => $minLng, 'minLat' => $minLat, 'maxLng' => $maxLng, 'maxLat' => $maxLat];
    }

    private function texto(string $campo): ?string
    {
        $valor = trim((string) $this->input($campo, ''));

        return $valor === '' ? null : $valor;
    }
}
