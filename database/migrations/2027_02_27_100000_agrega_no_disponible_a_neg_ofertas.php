<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marca las ofertas que se retiran solas cuando quien opera cierra otro trato (ADR 0118). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('neg_ofertas', function (Blueprint $table) {
            $table->boolean('no_disponible')->default(false)->after('es_definitiva');
        });
    }

    public function down(): void
    {
        Schema::table('neg_ofertas', function (Blueprint $table) {
            $table->dropColumn('no_disponible');
        });
    }
};
