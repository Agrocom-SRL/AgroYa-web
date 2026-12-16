<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retira WhatsApp del producto (ADR 0086, que reemplaza al 0082): borra las filas `integraciones.whatsapp_*` que quedaron
 * en `plt_configuraciones` (identificador del número, plantilla, idioma y token de Meta). Es idempotente. `down()` no las
 * recrea: sin la clave en el catálogo no tendrían efecto, y el token no debe volver a la base.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('plt_configuraciones')->where('clave', 'like', 'integraciones.whatsapp\_%')->delete();
    }

    public function down(): void {}
};
