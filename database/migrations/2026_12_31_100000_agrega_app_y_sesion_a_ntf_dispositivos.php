<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0059: el token de push queda ligado a la sesión del aparato y dice a qué app pertenece.
 *
 * - `app`: `cliente` o `proveedor` (flavor `operador` de la app móvil), tomada del tipo de la cuenta; sirve para
 *   escoger el destino del aviso por app y para diagnosticar.
 * - `token_dispositivo_id`: id de la sesión (`sec_tokens_dispositivo`) con la que se registró. Entero plano, sin
 *   llave foránea ni relación entre módulos (ADR 0011): al revocarse la sesión, Notificaciones borra el token por evento.
 *   Un aparato = una sesión: al cerrar sesión o revocar el dispositivo el token de push deja de existir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ntf_dispositivos', function (Blueprint $table) {
            $table->string('app', 10)->nullable()->after('plataforma');
            $table->unsignedBigInteger('token_dispositivo_id')->nullable()->after('app');
            $table->index(['token_dispositivo_id'], 'ntf_dispositivos_token_dispositivo_id_index');
        });

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}ntf_dispositivos`
            ADD CONSTRAINT `{$p}ntf_dispositivos_app_check` CHECK (`app` IS NULL OR `app` IN ('cliente', 'proveedor'))
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}ntf_dispositivos` DROP CONSTRAINT `{$p}ntf_dispositivos_app_check`");
        }

        Schema::table('ntf_dispositivos', function (Blueprint $table) {
            $table->dropIndex('ntf_dispositivos_token_dispositivo_id_index');
            $table->dropColumn(['app', 'token_dispositivo_id']);
        });
    }
};
