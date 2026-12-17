<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Borra `correo.remitente` cuando quedó con el remitente de la demo (`no-responder@agrocom.demo`), que sembraba
 * `PlataformaDemoSeeder`. El correo sale solo por Gmail o Google Workspace y el remitente es también el usuario SMTP:
 * una dirección `@agrocom.demo` no sirve y solo confunde en la pestaña Correo. Un remitente que cargó el
 * administrador no se toca. Idempotente; `down()` no recrea nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $filas = DB::table('plt_configuraciones')->where('clave', 'correo.remitente')->get(['id', 'valor']);

        foreach ($filas as $fila) {
            try {
                $valor = $fila->valor === null ? '' : trim(Crypt::decryptString($fila->valor));
            } catch (Throwable) {
                continue;
            }

            if (str_ends_with(mb_strtolower($valor), '@agrocom.demo')) {
                DB::table('plt_configuraciones')->where('id', $fila->id)->delete();
            }
        }
    }

    public function down(): void {}
};
