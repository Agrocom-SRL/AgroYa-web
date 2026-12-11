<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Deja el catálogo de cultivos al día en cualquier base: el despliegue corre migraciones y no seeders, así que los
 * cultivos agregados después de la instalación («Pasto» y «Potrero» como `pastura`, «Banana» como `cultivo`) llegan por aquí.
 *
 * Solo inserta lo que falta: si ya existe una fila con ese nombre (sin distinguir mayúsculas, incluida la de baja lógica)
 * no hace nada, así que lo que el administrador renombró, desactivó o eliminó no se revive ni se reactiva. La lista vive
 * dentro de la migración a propósito: una migración no depende de código que cambia después.
 */
return new class extends Migration
{
    public function up(): void
    {
        $catalogo = [
            'Pasto' => 'pastura',
            'Potrero' => 'pastura',
            'Banana' => 'cultivo',
        ];

        foreach ($catalogo as $nombre => $categoria) {
            $existe = DB::table('sol_cultivos')->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->exists();

            if ($existe) {
                continue;
            }

            DB::table('sol_cultivos')->insert([
                'nombre' => $nombre,
                'categoria' => $categoria,
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Intencionalmente vacío: son datos de catálogo que pueden estar en uso por solicitudes; no se borran al revertir.
    }
};
