<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_datos_sitio` — datos públicos de la empresa que muestran el sitio web,
 * el pie, las páginas legales, soporte y eliminación de cuenta (Sistema ›
 * Datos de la empresa). Fila única, todo opcional: lo vacío no se muestra.
 *
 * Solo Schema builder, sin SQL propio de un motor: corre igual en PostgreSQL,
 * MariaDB y la SQLite de las pruebas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sec_datos_sitio')) {
            return;
        }

        Schema::create('sec_datos_sitio', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social')->nullable();
            $table->string('nit', 50)->nullable();
            $table->string('correo_soporte')->nullable();
            $table->string('telefono_soporte', 50)->nullable();
            $table->string('whatsapp_soporte', 50)->nullable();
            $table->string('direccion')->nullable();
            $table->string('ciudad', 120)->nullable();
            $table->string('url_publica')->nullable();
            $table->string('play_cliente_url')->nullable();
            $table->string('play_operador_url')->nullable();
            $table->string('appstore_cliente_url')->nullable();
            $table->string('appstore_operador_url')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_datos_sitio');
    }
};
