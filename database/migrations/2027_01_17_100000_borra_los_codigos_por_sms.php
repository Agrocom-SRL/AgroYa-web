<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Borra los códigos y las verificaciones que salieron por SMS (ADR 0089, enmienda del 2026-12-17): el canal `sms` ya no
 * existe y el código va solo por correo. Las columnas `canal` son texto, no enum, así que solo quedan filas viejas. Son
 * datos temporales (vencen a los 10 minutos), así que se borran sin convertirlas. `down()` no las recupera.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sec_codigos_verificacion', 'sec_verificaciones_telefono'] as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'canal')) {
                DB::table($tabla)->where('canal', 'sms')->delete();
            }
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás: los códigos borrados eran temporales.
    }
};
