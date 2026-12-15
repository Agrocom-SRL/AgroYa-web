<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Retira las claves de WhatsApp que solo servían a la verificación inversa del ADR 0071 (ADR 0082): el número de la
 * empresa, el secreto de la app de Meta y el token de verificación del webhook, más el WABA ID, que el envío por
 * plantilla no usa. Las filas se borran del todo y es idempotente. `down()` no las recrea: sin la clave en el
 * catálogo no tendrían efecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('plt_configuraciones')->whereIn('clave', [
            'integraciones.whatsapp_numero',
            'integraciones.whatsapp_waba_id',
            'integraciones.whatsapp_app_secret',
            'integraciones.whatsapp_verify_token',
        ])->delete();
    }

    public function down(): void {}
};
