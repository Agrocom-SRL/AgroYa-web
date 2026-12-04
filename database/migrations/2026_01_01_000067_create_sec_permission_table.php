<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `sec_permission` — módulo SEC. Estado vigente de la tabla (ADR 0024).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sec_permission', function (Blueprint $table) {
            $table->id();
            $table->string('code', 150);
            $table->string('description', 200);
            $table->boolean('state')->default(true);
            $table->string('ambito', 10)->default('panel');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->datetimes();
            $table->softDeletesDatetime();
            $table->unique(['code'], 'sec_permission_code_unique');
        });

        // Las pruebas levantan el esquema en SQLite, que no admite ADD CONSTRAINT.
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $p = DB::getTablePrefix();
        DB::statement(<<<SQL
            ALTER TABLE `{$p}sec_permission`
            ADD CONSTRAINT `{$p}sec_permission_ambito_check` CHECK (`ambito` IN ('panel', 'app')),
            ADD CONSTRAINT `{$p}sec_permission_code_check` CHECK ((`code` REGEXP '(?-i)^[a-z0-9_]+[.][a-z0-9_]+[.][a-z0-9_]+$'))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sec_permission');
    }
};
