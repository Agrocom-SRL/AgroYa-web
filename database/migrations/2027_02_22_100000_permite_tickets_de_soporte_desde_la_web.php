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
        });

        $this->restringirApp("'cliente', 'operador', 'web'");
    }

    public function down(): void
    {
        // Los tickets de la web no caben en el esquema anterior: la columna `usuario_id` se deja anulable.
        Schema::table('sop_tickets', function (Blueprint $table) {
            $table->dropColumn(['contacto_nombre', 'contacto_correo', 'contacto_celular']);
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
