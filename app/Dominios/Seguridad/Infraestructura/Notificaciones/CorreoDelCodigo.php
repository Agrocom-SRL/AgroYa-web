<?php

namespace App\Dominios\Seguridad\Infraestructura\Notificaciones;

use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;

/**
 * Plantilla única del correo con un código de un solo uso: la usan la notificación {@see CodigoDeVerificacion} (correo
 * real) y el correo de desarrollo que reemplaza al SMS en local. Arma el asunto y los datos de las vistas
 * `correos.codigo` (HTML) y `correos.codigo-texto` (texto plano).
 *
 * El código va primero en el asunto y en la primera línea del cuerpo: así Gmail ofrece «Copiar código» y el correo de
 * iOS y macOS lo sugiere al completar el campo en la app. Un botón de copiar con JS no funciona en clientes de correo.
 *
 * Los colores no pueden ser variables CSS (los clientes de correo no las resuelven) y las vistas Blade no admiten
 * literales de color (invariante 11), así que viven aquí, copiados de `resources/css/tokens/primitives/brand.css`.
 */
final class CorreoDelCodigo
{
    public const VISTA_HTML = 'correos.codigo';

    public const VISTA_TEXTO = 'correos.codigo-texto';

    /** Paleta del tema claro (brand.css, `--ag-brand-light-*`). */
    private const CLARO = [
        'fondo' => '#f3f5f1',
        'superficie' => '#ffffff',
        'borde' => '#dde4dc',
        'texto' => '#202a2e',
        'texto2' => '#68756d',
        'primario' => '#347a36',
        'contenedor_primario' => '#e1eedd',
        'sobre_contenedor_primario' => '#22562a',
        'grafito' => '#29343a',
        'sobre_grafito' => '#ffffff',
        'contenedor_ambar' => '#fdf0d3',
        'sobre_contenedor_ambar' => '#7a4b00',
    ];

    /** Paleta del tema oscuro (brand.css, `--ag-brand-dark-*`), para los clientes que respetan `prefers-color-scheme`. */
    private const OSCURO = [
        'fondo' => '#17251c',
        'superficie' => '#293832',
        'borde' => '#405247',
        'texto' => '#edf3ec',
        'texto2' => '#aab8ac',
        'primario' => '#62b66a',
        'contenedor_primario' => '#2e4a35',
        'sobre_contenedor_primario' => '#a8dcac',
        'contenedor_ambar' => '#4a3a17',
        'sobre_contenedor_ambar' => '#ffd488',
    ];

    public static function asunto(string $codigo): string
    {
        return __('seguridad.codigos.correo_asunto', ['codigo' => $codigo]);
    }

    /**
     * Datos de las dos vistas. `$aviso` es una línea extra (p. ej. el aviso del entorno local); nula, no se muestra.
     *
     * @return array<string, mixed>
     */
    public static function datos(string $codigo, string $nombre, PropositoDeCodigo $proposito, int $vigenciaMinutos, ?string $aviso = null): array
    {
        $sitio = (string) config('legal.sitio', 'https://agroya.com.bo');

        return [
            'codigo' => $codigo,
            'primeraLinea' => __('seguridad.codigos.correo_primera_linea', ['codigo' => $codigo]),
            'saludo' => trim($nombre) === ''
                ? __('seguridad.codigos.correo_saludo_sin_nombre')
                : __('seguridad.codigos.correo_saludo', ['nombre' => trim($nombre)]),
            'motivo' => __('seguridad.codigos.correo_motivo.'.$proposito->value),
            'etiqueta' => __('seguridad.codigos.correo_etiqueta'),
            'copiar' => __('seguridad.codigos.correo_copiar'),
            'vigencia' => __('seguridad.codigos.correo_vigencia', ['minutos' => $vigenciaMinutos]),
            'seguridad' => __('seguridad.codigos.correo_ignorar'),
            'aviso' => $aviso,
            'producto' => (string) config('legal.producto', 'AgroYa'),
            'pie' => __('seguridad.codigos.correo_pie', ['titular' => (string) config('legal.titular', 'Agrocom')]),
            'sitio' => $sitio,
            'sitioVisible' => preg_replace('#^https?://#', '', rtrim($sitio, '/')),
            'claro' => self::CLARO,
            'oscuro' => self::OSCURO,
        ];
    }
}
