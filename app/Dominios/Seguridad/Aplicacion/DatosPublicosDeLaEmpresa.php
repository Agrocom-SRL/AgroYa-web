<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosEmpresa;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosFiscales;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Datos públicos de la empresa tal como los muestran el sitio, el pie, las
 * páginas legales, soporte y eliminación de cuenta.
 *
 * Cada dato vive en un solo lugar del panel (Organización) y aquí solo se lee:
 * - razón social y NIT, de `sec_datos_fiscales` (pestaña «Facturación»);
 * - nombre, correo, teléfono y dirección, de `sec_datos_empresa` (pestaña
 *   «Organización»);
 * - WhatsApp, ciudad, dominio público y fichas de las tiendas, de
 *   `sec_datos_sitio` (pestaña «Sitio público»).
 *
 * Si un dato está vacío en su tabla, se usa su valor de entorno
 * (`config/legal.php`, `config/sitio.php`). Lo que sigue vacío vuelve `null` y
 * la vista omite esa línea: nunca se muestra un marcador.
 *
 * Las tres filas se guardan juntas en caché sin vencimiento; cada caso de uso
 * que guarda una de ellas ({@see GuardarDatosEmpresa}, {@see GuardarDatosFiscales},
 * {@see GuardarDatosSitio}) la olvida. Si alguna tabla todavía no existe (una
 * base sin migrar), el sitio sigue con los valores de entorno.
 */
final class DatosPublicosDeLaEmpresa
{
    public const CLAVE_CACHE = 'sitio.datos_publicos';

    /**
     * @return array{
     *     nombre: ?string, razon_social: ?string, nit: ?string, correo: ?string, telefono: ?string, whatsapp: ?string,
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
            'razon_social' => $dato('fiscal', 'razon_social_fiscal', config('legal.empresa.razon_social')),
            'nit' => $dato('fiscal', 'nit', config('legal.empresa.nit')),
            'correo' => $dato('empresa', 'email', config('legal.contacto.correo')),
            'telefono' => $dato('empresa', 'telefono', config('legal.contacto.telefono')),
            'whatsapp' => $dato('sitio', 'whatsapp_soporte', config('legal.contacto.whatsapp')),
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

    /** @return array{empresa: array<string, mixed>, fiscal: array<string, mixed>, sitio: array<string, mixed>} */
    private function filas(): array
    {
        /** @var array{empresa: array<string, mixed>, fiscal: array<string, mixed>, sitio: array<string, mixed>}|null $enCache */
        $enCache = Cache::get(self::CLAVE_CACHE);

        if (is_array($enCache)) {
            return $enCache;
        }

        try {
            $filas = [
                'empresa' => SecDatosEmpresa::query()->first()?->only(['nombre', 'email', 'telefono', 'direccion']) ?? [],
                'fiscal' => SecDatosFiscales::query()->first()?->only(['razon_social_fiscal', 'nit']) ?? [],
                'sitio' => SecDatosSitio::query()->first()?->only(SecDatosSitio::CAMPOS) ?? [],
            ];
        } catch (QueryException) {
            // Base sin migrar: se responde con los valores de entorno y no se
            // guarda en caché, para leer las tablas en cuanto existan.
            return ['empresa' => [], 'fiscal' => [], 'sitio' => []];
        }

        Cache::forever(self::CLAVE_CACHE, $filas);

        return $filas;
    }

    private function limpio(mixed $valor): ?string
    {
        return is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
    }
}
