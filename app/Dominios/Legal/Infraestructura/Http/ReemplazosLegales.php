<?php

namespace App\Dominios\Legal\Infraestructura\Http;

/**
 * Valor real de cada marcador (`:producto`, `:titular`…) de un documento legal. Lo usan la página
 * pública, que lo sustituye en el texto, y el editor del panel, que lo muestra como etiqueta.
 */
final class ReemplazosLegales
{
    /**
     * @param  array<string, mixed>  $empresa
     * @return array<string, string>
     */
    public static function de(array $empresa): array
    {
        return [
            ':producto' => (string) config('legal.producto'),
            ':titular' => (string) config('legal.titular'),
            ':sitio_empresa' => (string) config('legal.sitio_empresa'),
            ':sitio' => (string) ($empresa['url_publica'] ?? config('legal.sitio')),
            ':direccion' => (string) ($empresa['direccion'] ?? ''),
            ':meses' => (string) config('legal.conservacion_verificacion_meses'),
            ':dias_sin_antecedentes' => (string) config('legal.conservacion_verificacion_dias_sin_antecedentes'),
            ':gracia' => (string) config('legal.eliminacion_gracia_dias'),
            ':plazo' => (string) config('legal.eliminacion_plazo_dias'),
            ':respaldos' => (string) config('legal.respaldos_dias'),
            ':servicio_meses' => (string) config('legal.conservacion_servicio_meses'),
            ':emergencia_dias' => (string) config('legal.conservacion_emergencia_dias'),
        ];
    }
}
