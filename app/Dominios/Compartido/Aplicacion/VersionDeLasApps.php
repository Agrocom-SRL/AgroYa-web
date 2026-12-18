<?php

namespace App\Dominios\Compartido\Aplicacion;

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;

/**
 * Versión mínima y recomendada de cada app y plataforma (ADR 0099, paso 1). Los valores se editan en
 * Panel › Configuración (grupo `apps`); sin fila en el panel responde `config/apps.php`.
 */
final class VersionDeLasApps
{
    public const array APPS = ['cliente', 'operador'];

    public const array PLATAFORMAS = ['android', 'ios'];

    public function __construct(private readonly LecturaConfiguracion $configuracion) {}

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

    private function valor(string $app, string $plataforma, string $campo): ?string
    {
        $valor = $this->configuracion->valor("apps.{$app}_{$plataforma}_{$campo}");

        return $valor === null || trim($valor) === '' ? null : trim($valor);
    }
}
