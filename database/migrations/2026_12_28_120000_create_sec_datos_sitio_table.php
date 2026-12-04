<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_datos_sitio` — lo que solo usa el sitio público y no existe en otra
 * tabla (Organización › pestaña «Sitio público»): WhatsApp de soporte, ciudad,
 * dominio público y las fichas de las dos apps en las tiendas. Razón social y
 * NIT viven en `sec_datos_fiscales`; nombre, correo, teléfono y dirección, en
 * `sec_datos_empresa`: no se repiten aquí. Fila única, todo opcional.
 *
 * Solo Schema builder, sin SQL propio de un motor: corre igual en MariaDB y
 * en la SQLite de las pruebas. Fechas DATETIME como el resto (ADR 0055).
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
            $table->string('whatsapp_soporte', 50)->nullable();
            $table->string('ciudad', 120)->nullable();
            $table->string('url_publica')->nullable();
            $table->string('play_cliente_url')->nullable();
            $table->string('play_operador_url')->nullable();
            $table->string('appstore_cliente_url')->nullable();
            $table->string('appstore_operador_url')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_datos_sitio');
    }
};
