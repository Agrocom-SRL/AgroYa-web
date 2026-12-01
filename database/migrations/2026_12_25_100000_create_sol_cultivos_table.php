<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sol_cultivos`: los tipos de cultivo que el administrador mantiene desde el panel y que la
 * app del cliente ofrece como SUGERENCIAS al describir un terreno. El cultivo del terreno sigue
 * siendo texto libre (máx. 80): este catálogo no lo restringe ni lo referencia. El antiguo
 * `com_cultivos` quedó en el esquema `respaldo_contratos_y_ordenes` y no se usa.
 *
 * El nombre es único entre los no borrados, sin distinguir mayúsculas (índice parcial): borrar
 * lógicamente un cultivo libera su nombre. Solo crea: `down()` borra la tabla que creó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sol_cultivos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->boolean('activo')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        $prefijo = DB::getTablePrefix();

        DB::statement("CREATE UNIQUE INDEX {$prefijo}sol_cultivos_nombre_unico ON {$prefijo}sol_cultivos (lower(nombre)) WHERE deleted_at IS NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('sol_cultivos');
    }
};
