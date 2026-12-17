<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * La pestaña Correo queda en tres campos (remitente, contraseña de aplicación y nombre) y la conexión es fija: Gmail o
 * Google Workspace, smtp.gmail.com, 465, SSL. El remitente es también el usuario SMTP. Esta migración deja los datos
 * guardados como el código nuevo los lee, y es idempotente:
 *
 * 1. Si hay `correo.usuario` con un correo válido, el remitente pasa a ser ese valor aunque ya tuviera otro: el
 *    remitente ahora es también el usuario SMTP, y el usuario viejo era la cuenta con que Gmail aceptaba la sesión
 *    (un remitente distinto, p. ej. el `no-responder@agrocom.demo` de la demo, haría fallar el inicio de sesión).
 * 2. Borra `correo.proveedor`, `correo.host`, `correo.puerto`, `correo.cifrado` y `correo.usuario`: salieron del
 *    catálogo y nadie los lee. Son configuración sin valor de negocio, igual que `mapas.proveedor_preferido`
 *    (2027_01_10_100000).
 *
 * `valor` va cifrado con `APP_KEY` (cast `encrypted` de `Configuracion`); acá se lee y escribe con el mismo
 * `Crypt::encryptString`. `down()` no recrea nada: sin las claves en el catálogo no tendrían efecto.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tabla = DB::table('plt_configuraciones');
        $leer = function (string $clave): ?object {
            return DB::table('plt_configuraciones')->where('clave', $clave)->whereNull('deleted_at')->first();
        };
        $texto = function (?object $fila): string {
            if ($fila === null || $fila->valor === null) {
                return '';
            }

            try {
                return trim(Crypt::decryptString($fila->valor));
            } catch (Throwable) {
                return '';
            }
        };

        $usuario = $texto($leer('correo.usuario'));
        $remitente = $leer('correo.remitente');

        if (filter_var($usuario, FILTER_VALIDATE_EMAIL) && $texto($remitente) !== $usuario) {
            $ahora = now();

            if ($remitente !== null) {
                DB::table('plt_configuraciones')->where('id', $remitente->id)->update(['valor' => Crypt::encryptString($usuario), 'updated_at' => $ahora]);
            } else {
                DB::table('plt_configuraciones')->insert([
                    'clave' => 'correo.remitente',
                    'valor' => Crypt::encryptString($usuario),
                    'grupo' => 'correo',
                    'es_secreto' => false,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
            }
        }

        $tabla->whereIn('clave', ['correo.proveedor', 'correo.host', 'correo.puerto', 'correo.cifrado', 'correo.usuario'])->delete();
    }

    public function down(): void {}
};
