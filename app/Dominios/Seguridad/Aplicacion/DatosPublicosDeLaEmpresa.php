<?php

namespace App\Dominios\Seguridad\Aplicacion;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecDatosSitio;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

/**
 * Datos públicos de la empresa tal como los muestran el sitio, el pie, las
 * páginas legales, soporte y eliminación de cuenta.
 *
 * Cada dato sale de la fila de `sec_datos_sitio` (Sistema › Datos de la
 * empresa) y, si está vacío ahí, de su valor de entorno (`config/legal.php`,
 * `config/sitio.php`). Lo que sigue vacío vuelve `null` y la vista omite esa
 * línea: nunca se muestra un marcador.
 *
 * La fila se guarda en caché sin vencimiento; {@see GuardarDatosSitio} la
 * olvida al guardar. Si la tabla todavía no existe (una base sin migrar), el
 * sitio sigue con los valores de entorno.
 */
final class DatosPublicosDeLaEmpresa
{
    public const CLAVE_CACHE = 'sitio.datos_publicos';

    /**
     * @return array{
     *     razon_social: ?string, nit: ?string, correo: ?string, telefono: ?string, whatsapp: ?string,
     *     direccion: ?string, ciudad: ?string, url_publica: ?string,
     *     tiendas: array{cliente: array{google_play: ?string, app_store: ?string}, operador: array{google_play: ?string, app_store: ?string}}
     * }
     */
    public function todos(): array
    {
        $fila = $this->fila();

        $dato = fn (string $campo, mixed $respaldo = null): ?string => $this->limpio($fila[$campo] ?? null) ?? $this->limpio($respaldo);

        return [
            'razon_social' => $dato('razon_social', config('legal.empresa.razon_social')),
            'nit' => $dato('nit', config('legal.empresa.nit')),
            'correo' => $dato('correo_soporte', config('legal.contacto.correo')),
            'telefono' => $dato('telefono_soporte', config('legal.contacto.telefono')),
            'whatsapp' => $dato('whatsapp_soporte', config('legal.contacto.whatsapp')),
            'direccion' => $dato('direccion', config('legal.direccion')),
            'ciudad' => $dato('ciudad'),
            'url_publica' => $dato('url_publica', config('legal.sitio')),
            'tiendas' => [
                'cliente' => [
                    'google_play' => $dato('play_cliente_url', config('sitio.tiendas.cliente.google_play')),
                    'app_store' => $dato('appstore_cliente_url', config('sitio.tiendas.cliente.app_store')),
                ],
                'operador' => [
                    'google_play' => $dato('play_operador_url', config('sitio.tiendas.operador.google_play')),
                    'app_store' => $dato('appstore_operador_url', config('sitio.tiendas.operador.app_store')),
                ],
            ],
        ];
    }

    public function olvidar(): void
    {
        Cache::forget(self::CLAVE_CACHE);
    }

    /** @return array<string, mixed> */
    private function fila(): array
    {
        try {
            /** @var array<string, mixed> */
            return Cache::rememberForever(self::CLAVE_CACHE, function (): array {
                $fila = SecDatosSitio::query()->first();

                return $fila === null ? [] : $fila->only(SecDatosSitio::CAMPOS);
            });
        } catch (QueryException) {
            return [];
        }
    }

    private function limpio(mixed $valor): ?string
    {
        return is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
    }
}
