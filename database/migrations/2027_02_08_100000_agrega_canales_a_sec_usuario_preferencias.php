<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Decisión del dueño (noche del 2026-12-21, ADR 0099 punto 5, `docs/gestion/avance-migracion.md` Eje 3): los canales
 * del aviso — sonido y vibración — pasan al servidor, igual que el tema. Van en la misma tabla y el mismo módulo
 * (`sec_usuario_preferencias`, Seguridad) en una columna JSON, para no sumar una columna por canal cuando la app pida
 * sonido por tipo de aviso (ADR 0072). Sin fila o sin `canales`, los dos valen `true` ({@see PreferenciasDeApp::de()}).
 * Aditiva y reversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_usuario_preferencias', function (Blueprint $table) {
            $table->json('canales')->nullable()->after('idioma');
        });
    }

    public function down(): void
    {
        Schema::table('sec_usuario_preferencias', function (Blueprint $table) {
            $table->dropColumn('canales');
        });
    }
};
