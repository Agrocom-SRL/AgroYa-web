<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sop_tickets` admite el formulario público de `/soporte` (ADR 0112): sin cuenta, con `app = web` y el contacto
 * que la persona escribió, sin verificar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sop_tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('usuario_id')->nullable()->change();
            $table->string('tipo_cuenta', 10)->nullable()->change();
            $table->string('contacto_nombre', 120)->nullable();
            $table->string('contacto_correo', 190)->nullable();
            $table->string('contacto_celular', 20)->nullable();
            $table->dateTime('datos_borrados_en')->nullable();
        });

        $this->restringirApp("'cliente', 'operador', 'web'");
    }

    /**
     * El código anterior no sabe leer un ticket sin cuenta, así que al revertir se PIERDEN todos los tickets del
     * formulario público: la fila, su historial, sus mensajes, sus avisos de la campana y sus correos pendientes. Las
     * entradas de la bitácora quedan. Los tickets de las apps no se tocan.
     */
    public function down(): void
    {
        $web = fn () => DB::table('sop_tickets')->where('app', 'web')->select('id');

        foreach (['sop_adjuntos', 'sop_mensajes', 'sop_ticket_cambios_estado'] as $tabla) {
            DB::table($tabla)->whereIn('ticket_id', $web())->delete();
        }

        foreach (['ntf_notificaciones', 'ntf_correos_administrador'] as $tabla) {
            if (Schema::hasTable($tabla)) {
                DB::table($tabla)->where('recurso_tipo', 'ticket')->whereIn('recurso_id', $web())->delete();
            }
        }

        DB::table('sop_tickets')->where('app', 'web')->delete();

        $this->restringirApp("'cliente', 'operador'");

        Schema::table('sop_tickets', function (Blueprint $table) {
            $table->dropColumn(['contacto_nombre', 'contacto_correo', 'contacto_celular', 'datos_borrados_en']);
            $table->unsignedBigInteger('usuario_id')->nullable(false)->change();
            $table->string('tipo_cuenta', 10)->nullable(false)->change();
        });
    }

    private function restringirApp(string $valores): void
    {
        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement("ALTER TABLE `{$p}sop_tickets` DROP CONSTRAINT `{$p}sop_tickets_app_check`");
        DB::statement("ALTER TABLE `{$p}sop_tickets` ADD CONSTRAINT `{$p}sop_tickets_app_check` CHECK (`app` IN ({$valores}))");
    }
};
