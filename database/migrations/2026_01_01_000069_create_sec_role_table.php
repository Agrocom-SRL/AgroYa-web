<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_role` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_role', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30);
            $table->string('description', 150);
            $table->boolean('state')->default(true);
            $table->string('ambito', 10)->default('panel');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['name'], 'sec_role_name_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sec_role`
            ADD CONSTRAINT `{$p}sec_role_ambito_check` CHECK (`ambito` IN ('panel', 'app'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_role');
    }
};
