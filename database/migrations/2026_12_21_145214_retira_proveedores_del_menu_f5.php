<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fase 5 de la reorganización del panel (ADR 0096, `docs/diseno/reorganizacion-panel.md`, §5): el ítem "Proveedores"
 * sale del menú (soft delete, invariante 8), porque su contenido se absorbe en la ficha única de Operadores. Las rutas
 * GET de Proveedores redirigen con 301 a la ficha del operador titular del proveedor; las de escritura se renombran
 * junto con sus formularios. El módulo `Proveedores` sigue por dentro, escribiendo sus tablas — el cambio es visual.
 *
 * Idempotente: actualiza el campo `deleted_at` de la fila `menu.cuentas.items.proveedores` si existe y no está borrada.
 * `down()` lo restaura (marca `deleted_at` como NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sec_menus')
            ->where('label', 'menu.cuentas.items.proveedores')
            ->whereNotNull('padre_id')
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('sec_menus')
            ->where('label', 'menu.cuentas.items.proveedores')
            ->whereNotNull('padre_id')
            ->whereNotNull('deleted_at')
            ->update(['deleted_at' => null, 'updated_at' => now()]);
    }
};
