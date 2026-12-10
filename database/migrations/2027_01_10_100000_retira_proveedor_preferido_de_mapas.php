<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retira `mapas.proveedor_preferido` (ADR 0080): la regla es una sola, con llave de Google Maps se usa Google y sin
 * ella Leaflet + Esri. Es una preferencia de configuración sin valor de negocio, así que la fila se borra del todo
 * (no pasa a `respaldo_*`) y es idempotente. `down()` no la recrea: sin la clave en el catálogo no tendría efecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('plt_configuraciones')->where('clave', 'mapas.proveedor_preferido')->delete();
    }

    public function down(): void {}
};
