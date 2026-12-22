<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cómo están dispuestos los lotes a fumigar (todo junto, en lotes separados cercanos o en lotes
 * distantes entre sí): lo declara el cliente para que el operador cotice. Opcional (nullable): las
 * solicitudes existentes y las apps viejas no lo mandan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->string('disposicion_lotes', 12)->nullable()->after('limpieza');
        });

        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement("ALTER TABLE `{$p}sol_solicitudes_servicio` ADD CONSTRAINT `{$p}sol_solicitudes_servicio_disposicion_lotes_check` CHECK (((disposicion_lotes IS NULL) OR `disposicion_lotes` IN ('continuos', 'separados', 'distantes')))");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mariadb') {
            $p = DB::getTablePrefix();
            DB::statement("ALTER TABLE `{$p}sol_solicitudes_servicio` DROP CONSTRAINT `{$p}sol_solicitudes_servicio_disposicion_lotes_check`");
        }

        Schema::table('sol_solicitudes_servicio', function (Blueprint $table) {
            $table->dropColumn('disposicion_lotes');
        });
    }
};
