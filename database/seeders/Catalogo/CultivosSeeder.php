<?php

namespace Database\Seeders\Catalogo;

use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;
use Illuminate\Database\Seeder;

/**
 * Cultivos comunes de Bolivia que la app del cliente sugiere al describir un terreno. Corre en
 * todos los entornos y es idempotente por nombre (sin distinguir mayúsculas): un cultivo que el
 * administrador ya renombró, desactivó o eliminó desde el panel no se vuelve a crear ni a activar.
 */
class CultivosSeeder extends Seeder
{
    /** @var list<string> */
    private const CULTIVOS = [
        'Soya', 'Maíz', 'Trigo', 'Girasol', 'Sorgo', 'Arroz',
        'Caña de azúcar', 'Algodón', 'Chía', 'Frijol', 'Papa', 'Quinua', 'Pasto', 'Potrero',
    ];

    public function run(): void
    {
        foreach (self::CULTIVOS as $nombre) {
            $existe = Cultivo::withTrashed()->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->exists();

            if (! $existe) {
                Cultivo::query()->create(['nombre' => $nombre, 'activo' => true]);
            }
        }
    }
}
