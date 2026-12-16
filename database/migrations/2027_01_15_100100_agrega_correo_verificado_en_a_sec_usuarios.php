<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_usuarios.correo_verificado_en` (ADR 0087): cuándo se probó la posesión del correo con un código; nulo si se dio
 * sin verificar. El correo ya es único por tipo de cuenta (`sec_usuarios_email_tipo_cuenta_activo_unique`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->dateTime('correo_verificado_en')->nullable()->after('telefono_verificado_en');
        });
    }

    public function down(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->dropColumn('correo_verificado_en');
        });
    }
};
