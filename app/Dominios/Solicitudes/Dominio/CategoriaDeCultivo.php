<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Uso del terreno con que se agrupa el catálogo de cultivos: lo que se siembra y cosecha, o el
 * pasto y los potreros de pastoreo. El código viaja en la API; la etiqueta se muestra en panel y apps.
 */
enum CategoriaDeCultivo: string
{
    case Cultivo = 'cultivo';
    case Pastura = 'pastura';

    /** @return list<string> */
    public static function valores(): array
    {
        return array_map(fn (self $caso): string => $caso->value, self::cases());
    }

    /** Texto visible: «Cultivos» o «Pastos y potreros». */
    public function etiqueta(): string
    {
        return __('solicitudes.cultivos.categorias.'.$this->value);
    }

    /** Posición en el orden del catálogo: primero los cultivos, después las pasturas. */
    public function orden(): int
    {
        return match ($this) {
            self::Cultivo => 0,
            self::Pastura => 1,
        };
    }
}
