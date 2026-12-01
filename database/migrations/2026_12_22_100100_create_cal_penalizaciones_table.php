<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `cal_penalizaciones` (ADR 0052): la penalización de quien rescinde un servicio
 * adjudicado o en ejecución. Es un registro propio de quien la recibe: no escribe en
 * `cal_calificaciones` (nunca dos roles editan la misma fila) y cuenta como una
 * calificación de 1 estrella en el promedio de la parte penalizada. `parte` dice quién
 * rescindió y es la parte penalizada; `cliente_id` y `proveedor_id` guardan quiénes
 * eran las dos partes del servicio, para calcular la reputación sin recorrer otros
 * módulos. Única por `(solicitud_id, parte)`: una rescisión penaliza una sola vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cal_penalizaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('sol_solicitudes_servicio')->restrictOnDelete();
            $table->string('parte', 10);
            $table->unsignedBigInteger('cliente_id');
            $table->unsignedBigInteger('proveedor_id')->nullable();
            $table->foreignId('autor_usuario_id')->constrained('sec_user')->restrictOnDelete();
            $table->string('tipo', 20)->default('rescision');
            $table->text('motivo');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['proveedor_id', 'parte', 'id'], 'cal_penalizaciones_proveedor_index');
            $table->index(['cliente_id', 'parte', 'id'], 'cal_penalizaciones_cliente_index');
        });

        $prefijo = DB::getTablePrefix();

        DB::statement("CREATE UNIQUE INDEX {$prefijo}cal_penalizaciones_parte_unica ON {$prefijo}cal_penalizaciones (solicitud_id, parte) WHERE deleted_at IS NULL");

        // Solo pgsql: SQLite no soporta ADD CONSTRAINT (tests/Unit no migran).
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<SQL
                ALTER TABLE {$prefijo}cal_penalizaciones
                ADD CONSTRAINT {$prefijo}cal_penalizaciones_parte_chk CHECK (parte IN ('cliente', 'proveedor')),
                ADD CONSTRAINT {$prefijo}cal_penalizaciones_tipo_chk CHECK (tipo IN ('rescision'))
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cal_penalizaciones');
    }
};
