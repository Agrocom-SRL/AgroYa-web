<?php

namespace App\Dominios\Compartido\Aplicacion;

/**
 * Versión mínima y recomendada de cada app y plataforma (ADR 0099, paso 1). Los valores se leen
 * de `config/apps.php` (variables de entorno y valores por defecto).
 */
final class VersionDeLasApps
{
    public const array APPS = ['cliente', 'operador'];

    public const array PLATAFORMAS = ['android', 'ios'];

    /** @return array{minima: ?string, recomendada: ?string, url_tienda: ?string} */
    public function de(string $app, string $plataforma): array
    {
        return [
            'minima' => $this->valor($app, $plataforma, 'minima'),
            'recomendada' => $this->valor($app, $plataforma, 'recomendada'),
            'url_tienda' => $this->valor($app, $plataforma, 'url_tienda'),
        ];
    }

    /** Extrae `x.y.z` de una versión como `1.2.3`, `1.2.3+45` o `v1.2.3-beta`; `null` si no se puede leer. */
    public static function leer(?string $version): ?string
    {
        if ($version !== null && preg_match('/^\s*v?(\d+)\.(\d+)\.(\d+)/', $version, $m) === 1) {
            return "{$m[1]}.{$m[2]}.{$m[3]}";
        }

        return null;
    }

    /** `true` si la versión instalada se puede leer y es menor que la mínima (también legible). */
    public function esMenorQueLaMinima(string $app, string $plataforma, string $instalada): bool
    {
        $instalada = self::leer($instalada);
        $minima = self::leer($this->valor($app, $plataforma, 'minima'));

        return $instalada !== null && $minima !== null && version_compare($instalada, $minima, '<');
    }

    /** Interruptor del ADR 0106: tratar como versión vieja a la app que no envía ninguna cabecera `X-App*`. */
    public function bloqueaSinCabeceras(): bool
    {
        return (bool) config('apps.bloquear_sin_cabeceras');
    }

    private function valor(string $app, string $plataforma, string $campo): ?string
    {
        $valor = config("apps.{$app}.{$plataforma}.{$campo}");

        return $valor === null || trim((string) $valor) === '' ? null : trim((string) $valor);
    }
}
