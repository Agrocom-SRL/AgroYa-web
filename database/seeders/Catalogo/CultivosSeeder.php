<?php

namespace Database\Seeders\Catalogo;

use App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;
use Illuminate\Database\Seeder;

/**
 * Cultivos y pasturas comunes de Bolivia que la app del cliente sugiere al describir un terreno. Corre en
 * todos los entornos y es idempotente por nombre (sin distinguir mayúsculas): un cultivo que el
 * administrador ya renombró, desactivó o eliminó desde el panel no se vuelve a crear ni a activar.
 * Única corrección sobre filas existentes: «Pasto» y «Potrero» que sigan como `cultivo` pasan a `pastura`.
 */
class CultivosSeeder extends Seeder
{
    /** @var array<string, CategoriaDeCultivo> */
    private const CATALOGO = [
        'Soya' => CategoriaDeCultivo::Cultivo,
        'Maíz' => CategoriaDeCultivo::Cultivo,
        'Trigo' => CategoriaDeCultivo::Cultivo,
        'Girasol' => CategoriaDeCultivo::Cultivo,
        'Sorgo' => CategoriaDeCultivo::Cultivo,
        'Arroz' => CategoriaDeCultivo::Cultivo,
        'Caña de azúcar' => CategoriaDeCultivo::Cultivo,
        'Algodón' => CategoriaDeCultivo::Cultivo,
        'Chía' => CategoriaDeCultivo::Cultivo,
        'Frijol' => CategoriaDeCultivo::Cultivo,
        'Papa' => CategoriaDeCultivo::Cultivo,
        'Quinua' => CategoriaDeCultivo::Cultivo,
        'Banana' => CategoriaDeCultivo::Cultivo,
        'Pasto' => CategoriaDeCultivo::Pastura,
        'Potrero' => CategoriaDeCultivo::Pastura,
    ];

    public function run(): void
    {
        foreach (self::CATALOGO as $nombre => $categoria) {
            $existente = Cultivo::withTrashed()->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->first();

            if ($existente === null) {
                Cultivo::query()->create(['nombre' => $nombre, 'categoria' => $categoria, 'activo' => true]);
            } elseif ($categoria === CategoriaDeCultivo::Pastura && $existente->categoria !== CategoriaDeCultivo::Pastura) {
                $existente->categoria = CategoriaDeCultivo::Pastura;
                $existente->save();
            }
        }
    }
}
