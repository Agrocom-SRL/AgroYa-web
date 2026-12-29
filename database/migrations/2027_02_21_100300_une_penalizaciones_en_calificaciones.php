<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Mercado › Calificaciones (ADR 0111): una sola entrada; «Penalizaciones» pasa a ser una de sus pestañas. */
return new class extends Migration
{
    public function up(): void
    {
        $this->menu('panel.calificaciones.usuarios', now());
    }

    public function down(): void
    {
        $this->menu('panel.calificaciones.index', null);
    }

    private function menu(string $ruta, mixed $bajaDePenalizaciones): void
    {
        DB::table('sec_menus')->where('label', 'menu.solicitudes.items.calificaciones')
            ->update(['ruta' => $ruta, 'updated_at' => now()]);
        DB::table('sec_menus')->where('label', 'menu.solicitudes.items.sanciones')
            ->update(['deleted_at' => $bajaDePenalizaciones, 'updated_at' => now()]);
    }
};
