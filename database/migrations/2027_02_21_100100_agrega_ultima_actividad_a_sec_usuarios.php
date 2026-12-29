<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** `sec_usuarios.ultima_actividad_en` (ADR 0111). Se escribe como mucho una vez al día por cuenta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->dateTime('ultima_actividad_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sec_usuarios', function (Blueprint $table) {
            $table->dropColumn('ultima_actividad_en');
        });
    }
};
