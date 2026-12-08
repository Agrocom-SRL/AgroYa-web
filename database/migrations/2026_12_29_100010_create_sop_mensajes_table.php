<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sop_mensajes` — módulo SOP (tickets de soporte, ADR 0057).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sop_mensajes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('sop_tickets')->restrictOnDelete();
            $table->foreignId('autor_usuario_id')->constrained('sec_usuarios')->restrictOnDelete();
            $table->string('autor_rol', 10);
            $table->text('texto');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->index(['ticket_id', 'id'], 'sop_mensajes_ticket_id_id_index');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sop_mensajes`
            ADD CONSTRAINT `{$p}sop_mensajes_autor_rol_check` CHECK (`autor_rol` IN ('cliente', 'proveedor', 'soporte'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sop_mensajes');
    }
};
