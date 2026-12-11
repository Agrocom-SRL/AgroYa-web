<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR 0078: razón social y NIT pasan de `sec_datos_fiscales` a
 * `sec_datos_empresa` (opcionales), se agrega la jurisdicción de los textos
 * legales y se elimina `sec_datos_fiscales`. Es el único dato real de esa
 * tabla que se usaba; domicilio, actividad y leyenda no tenían consumidor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sec_datos_empresa', function (Blueprint $table) {
            $table->string('razon_social')->nullable()->after('rubro');
            $table->string('nit', 50)->nullable()->after('razon_social');
            $table->string('jurisdiccion')->nullable()->after('nit');
        });

        if (Schema::hasTable('sec_datos_fiscales')) {
            $fiscal = DB::table('sec_datos_fiscales')->whereNull('deleted_at')->orderBy('id')->first();

            if ($fiscal !== null) {
                DB::table('sec_datos_empresa')->whereNull('deleted_at')->update([
                    'razon_social' => $fiscal->razon_social_fiscal,
                    'nit' => $fiscal->nit,
                ]);
            }

            Schema::drop('sec_datos_fiscales');
        }
    }

    public function down(): void
    {
        Schema::create('sec_datos_fiscales', function (Blueprint $table) {
            $table->id();
            $table->string('razon_social_fiscal');
            $table->string('nit', 50);
            $table->string('domicilio_fiscal');
            $table->string('actividad_economica');
            $table->text('leyenda_pie')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
        });

        $empresa = DB::table('sec_datos_empresa')->whereNull('deleted_at')->orderBy('id')->first();

        if ($empresa !== null && ($empresa->razon_social !== null || $empresa->nit !== null)) {
            DB::table('sec_datos_fiscales')->insert([
                'razon_social_fiscal' => $empresa->razon_social ?? '',
                'nit' => $empresa->nit ?? '',
                'domicilio_fiscal' => $empresa->direccion ?? '',
                'actividad_economica' => '',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('sec_datos_empresa', function (Blueprint $table) {
            $table->dropColumn(['razon_social', 'nit', 'jurisdiccion']);
        });
    }
};
