<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_verificaciones_telefono`: columnas de la verificación del celular por código (ADR 0082). `app` (`cliente` o `proveedor`) fija el tipo
 * de cuenta que nacerá al verificar y queda nula en las filas del flujo inverso (ADR 0071); `intentos` cuenta las confirmaciones fallidas;
 * `enviada_en` y `reenviar_en` llevan el último envío y el mínimo entre dos envíos; `canal` dice por dónde salió el código. Todas son
 * opcionales o con valor por defecto: el flujo inverso vigente sigue igual.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_verificaciones_telefono', function (Blueprint $table) {
            $table->string('app', 10)->nullable()->after('telefono');
            $table->unsignedSmallInteger('intentos')->default(0)->after('app');
            $table->dateTime('enviada_en')->nullable()->after('intentos');
            $table->dateTime('reenviar_en')->nullable()->after('enviada_en');
            $table->string('canal', 20)->nullable()->after('reenviar_en');
        });
    }

    public function down(): void
    {
        Schema::table('sec_verificaciones_telefono', function (Blueprint $table) {
            $table->dropColumn(['app', 'intentos', 'enviada_en', 'reenviar_en', 'canal']);
        });
    }
};
