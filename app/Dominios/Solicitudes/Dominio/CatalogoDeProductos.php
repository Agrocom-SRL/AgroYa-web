<?php

namespace App\Dominios\Solicitudes\Dominio;

/**
 * Productos que el cliente puede marcar al pedir un servicio, por tipo de
 * insumo (HU-79). Es un catálogo cerrado de categorías, no de marcas: el
 * nombre comercial o la dosis siguen en `producto_indicado`. El nombre visible
 * de cada código vive en `lang/es/solicitudes.php` (`productos`).
 */
final class CatalogoDeProductos
{
    /** @var array<string, list<string>> */
    private const POR_TIPO = [
        'liquido' => ['insecticida', 'herbicida', 'fungicida', 'fertilizante', 'coadyuvante', 'antiespumante'],
        'solido' => ['fertilizante', 'semilla_pasto'],
    ];

    /** @return list<string> los códigos de productos de ese tipo de insumo, en el orden del catálogo. */
    public static function de(TipoInsumoSolicitud $tipo): array
    {
        return self::POR_TIPO[$tipo->value];
    }

    public static function pertenece(TipoInsumoSolicitud $tipo, string $codigo): bool
    {
        return in_array($codigo, self::de($tipo), true);
    }

    /** @return list<string> todos los códigos, sin repetir. */
    public static function codigos(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::POR_TIPO))));
    }
}
