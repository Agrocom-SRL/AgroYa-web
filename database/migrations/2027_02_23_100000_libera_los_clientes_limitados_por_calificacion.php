<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ninguna sanción se aplica sola (ADR 0113): quien tenía la publicación limitada por su calificación queda libre al desplegar.
 * Las restricciones que un administrador confirmó viven en `cal_restriccion_resoluciones` y no se tocan. La baja de prioridad
 * no guardaba nada: se calculaba al leer. Sin vuelta atrás: el límite ya no existe en el código.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sol_clientes')->whereNotNull('publicacion_limitada_en')->update(['publicacion_limitada_en' => null]);
    }

    public function down(): void {}
};
