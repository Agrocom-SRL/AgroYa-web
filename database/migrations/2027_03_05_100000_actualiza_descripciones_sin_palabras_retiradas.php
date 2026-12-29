<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Solo hay cuentas de cliente y de operador: el seeder usa `firstOrCreate` y no pisa lo ya
 * sembrado, así que las descripciones de catálogo cambian aquí. Solo se toca la que sigue
 * con el texto sembrado; una editada a mano se conserva.
 */
return new class extends Migration
{
    /** @var list<array{string, string, string, string}> tabla, clave (columna => valor), antes, después */
    private const CAMBIOS = [
        ['sec_roles', 'cliente', 'Cliente del marketplace: solicita servicios de fumigación y califica al proveedor.', 'Cliente del marketplace: solicita servicios de fumigación y califica al operador.'],
        ['sec_roles', 'proveedor', 'Proveedor del marketplace: gestiona su personal, sus drones y sus equipos desde la app.', 'Operador del marketplace: gestiona sus drones y sus documentos desde la app.'],
        ['sec_permisos', 'proveedores.proveedor.cambiar_celular', 'Cargar o corregir el celular con el que el titular de una cuenta de operador entra a su app (queda sin verificar y se cierran sus sesiones)', 'Cargar o corregir el celular con el que entra a su app una cuenta de operador (queda sin verificar y se cierran sus sesiones)'],
        ['sec_permisos', 'proveedores.proveedor.cambiar_correo', 'Cargar o corregir el correo con el que el titular de una cuenta de operador entra a su app (queda sin verificar y se cierran sus sesiones)', 'Cargar o corregir el correo con el que entra a su app una cuenta de operador (queda sin verificar y se cierran sus sesiones)'],
    ];

    public function up(): void
    {
        foreach (self::CAMBIOS as [$tabla, $clave, $antes, $despues]) {
            $this->cambiar($tabla, $clave, $antes, $despues);
        }
    }

    public function down(): void
    {
        foreach (self::CAMBIOS as [$tabla, $clave, $antes, $despues]) {
            $this->cambiar($tabla, $clave, $despues, $antes);
        }
    }

    private function cambiar(string $tabla, string $clave, string $antes, string $despues): void
    {
        DB::table($tabla)
            ->where($tabla === 'sec_roles' ? 'name' : 'code', $clave)
            ->where('description', $antes)
            ->update(['description' => $despues, 'updated_at' => now()]);
    }
};
