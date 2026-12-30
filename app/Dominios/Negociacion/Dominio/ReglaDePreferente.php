<?php

namespace App\Dominios\Negociacion\Dominio;

use Brick\Math\BigDecimal;

/**
 * Si una solicitud es preferente (ADR 0120): cumple al menos `$exigidos` de los criterios configurados (hectáreas, limpieza,
 * cultivo y provincia). Un criterio sin configurar no cuenta y un dato nulo de la solicitud no cumple el suyo. Pura.
 */
final readonly class ReglaDePreferente
{
    /**
     * @param  list<string>  $limpiezas
     * @param  list<string>  $cultivos
     * @param  list<string>  $provincias
     */
    public function __construct(
        public int $exigidos,
        public ?string $hectareasMinimas = null,
        public array $limpiezas = [],
        public array $cultivos = [],
        public array $provincias = [],
    ) {}

    public function esPreferente(?string $hectareas, ?string $limpieza, ?string $cultivo, ?string $provincia): bool
    {
        $cumplidos = [
            $this->hectareasMinimas !== null && $hectareas !== null && BigDecimal::of($hectareas)->isGreaterThanOrEqualTo(BigDecimal::of($this->hectareasMinimas)),
            $limpieza !== null && in_array($limpieza, $this->limpiezas, true),
            // El cultivo de la solicitud es texto: se compara sin mayúsculas ni espacios sobrantes.
            $cultivo !== null && in_array(self::normalizar($cultivo), array_map(self::normalizar(...), $this->cultivos), true),
            $provincia !== null && in_array($provincia, $this->provincias, true),
        ];

        return count(array_filter($cumplidos)) >= max(1, $this->exigidos);
    }

    private static function normalizar(string $texto): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $texto)));
    }
}
