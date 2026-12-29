<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Contratos\DatosPublicosEmpresa;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosEmpresa;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Datos públicos de la empresa tal como los muestran el sitio, el pie, las
 * páginas legales, soporte y eliminación de cuenta.
 *
 * Cada dato vive en un solo lugar del panel (Organización) y aquí solo se lee:
 * - nombre, razón social, NIT, jurisdicción, correo, teléfono y dirección, de
 *   `sec_datos_empresa` (pestaña «Empresa», ADR 0078);
 * - ciudad, dominio público y fichas de las tiendas, de
 *   `sec_datos_sitio` (pestaña «Sitio público»).
 *
 * Si un dato está vacío en su tabla, se usa su valor de entorno
 * (`config/legal.php`, `config/sitio.php`). Lo que sigue vacío vuelve `null` y
 * la vista omite esa línea: nunca se muestra un marcador.
 *
 * Las dos filas se guardan juntas en caché sin vencimiento; cada caso de uso
 * que guarda una de ellas ({@see GuardarDatosEmpresa} y
 * {@see GuardarDatosSitio}) la olvida. Si alguna tabla todavía no existe (una
 * base sin migrar), el sitio sigue con los valores de entorno.
 */
final class DatosPublicosDeLaEmpresa implements DatosPublicosEmpresa
{
    public const CLAVE_CACHE = 'sitio.datos_publicos';

    /**
     * @return array{
     *     nombre: ?string, razon_social: ?string, nit: ?string, jurisdiccion: ?string, correo: ?string, telefono: ?string,
     *     direccion: ?string, ciudad: ?string, url_publica: ?string,
     *     tiendas: array{cliente: array{google_play: ?string, app_store: ?string}, operador: array{google_play: ?string, app_store: ?string}}
     * }
     */
    public function todos(): array
    {
        $filas = $this->filas();

        $dato = fn (string $fuente, string $campo, mixed $respaldo = null): ?string => $this->limpio($filas[$fuente][$campo] ?? null) ?? $this->limpio($respaldo);

        return [
            'nombre' => $dato('empresa', 'nombre'),
            'razon_social' => $dato('empresa', 'razon_social', config('legal.empresa.razon_social')),
            'nit' => $dato('empresa', 'nit', config('legal.empresa.nit')),
            'jurisdiccion' => $dato('empresa', 'jurisdiccion', config('legal.empresa.jurisdiccion')),
            // Contacto único (ADR 0099 punto 7): `config('legal.contacto.*')` ya no tiene valor por defecto
            // (retirado de `config/legal.php` y de `.env.example`, invariante: ya no depende de `LEGAL_CONTACTO_*`);
            // queda solo como gancho de prueba para humos que no tocan la base (`tests/Feature/Legal/PaginasLegalesTest.php`).
            'correo' => $dato('empresa', 'email', config('legal.contacto.correo')),
            'telefono' => $dato('empresa', 'telefono', config('legal.contacto.telefono')),
            'direccion' => $dato('empresa', 'direccion', config('legal.direccion')),
            'ciudad' => $dato('sitio', 'ciudad'),
            'url_publica' => $dato('sitio', 'url_publica', config('legal.sitio')),
            'tiendas' => [
                'cliente' => [
                    'google_play' => $dato('sitio', 'play_cliente_url', config('sitio.tiendas.cliente.google_play')),
                    'app_store' => $dato('sitio', 'appstore_cliente_url', config('sitio.tiendas.cliente.app_store')),
                ],
                'operador' => [
                    'google_play' => $dato('sitio', 'play_operador_url', config('sitio.tiendas.operador.google_play')),
                    'app_store' => $dato('sitio', 'appstore_operador_url', config('sitio.tiendas.operador.app_store')),
                ],
            ],
        ];
    }

    public function olvidar(): void
    {
        Cache::forget(self::CLAVE_CACHE);
    }

    /** @return array{empresa: array<string, mixed>, sitio: array<string, mixed>} */
    private function filas(): array
    {
        /** @var array{empresa: array<string, mixed>, sitio: array<string, mixed>}|null $enCache */
        $enCache = Cache::get(self::CLAVE_CACHE);

        if (is_array($enCache)) {
            return $enCache;
        }

        try {
            $filas = [
                'empresa' => SecDatosEmpresa::query()->first()?->only(['nombre', 'razon_social', 'nit', 'jurisdiccion', 'email', 'telefono', 'direccion']) ?? [],
                'sitio' => SecDatosSitio::query()->first()?->only(SecDatosSitio::CAMPOS) ?? [],
            ];
        } catch (QueryException) {
            // Base sin migrar: se responde con los valores de entorno y no se
            // guarda en caché, para leer las tablas en cuanto existan.
            return ['empresa' => [], 'sitio' => []];
        }

        Cache::forever(self::CLAVE_CACHE, $filas);

        return $filas;
    }

    private function limpio(mixed $valor): ?string
    {
        return is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
    }
}
