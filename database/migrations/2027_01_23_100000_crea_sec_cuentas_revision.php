<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas de revisión de las tiendas (ADR 0097): correos de App Store y Google Play que entran con un código fijo
 * mientras el interruptor «Activas» está encendido. El código se guarda cifrado (cast `encrypted`) y la bitácora no lo
 * copia. Crea además el permiso `seguridad.cuenta_revision.gestionar` y lo otorga al rol `administrador`, porque
 * producción no vuelve a sembrar. Idempotente.
 */
return new class extends Migration
{
    private const PERMISO = 'seguridad.cuenta_revision.gestionar';

    public function up(): void
    {
        if (! Schema::hasTable('sec_cuentas_revision')) {
            Schema::create('sec_cuentas_revision', function (Blueprint $table) {
                $table->id();
                $table->string('correo', 190);
                $table->string('app', 20);
                $table->string('nota', 200)->nullable();
                $table->text('codigo');
                $table->unsignedInteger('ingresos')->default(0);
                $table->dateTime('ultimo_ingreso_en')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->datetimes();
                $table->softDeletesDatetime();
                $table->index(['correo', 'app'], 'sec_cuentas_revision_correo_app_index');
            });
        }

        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        $permisoId = DB::table('sec_permisos')->where('code', self::PERMISO)->value('id');

        if ($permisoId === null) {
            $permisoId = DB::table('sec_permisos')->insertGetId([
                'code' => self::PERMISO,
                'description' => 'Gestionar las cuentas de revisión de las tiendas',
                'state' => true,
                'ambito' => 'panel',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $rolId = Schema::hasTable('sec_roles') ? DB::table('sec_roles')->where('name', 'administrador')->value('id') : null;

        if ($rolId !== null && Schema::hasTable('sec_rol_permisos')
            && ! DB::table('sec_rol_permisos')->where('rol_id', $rolId)->where('permiso_id', $permisoId)->whereNull('deleted_at')->exists()) {
            DB::table('sec_rol_permisos')->insert(['rol_id' => $rolId, 'permiso_id' => $permisoId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sec_permisos')) {
            $permisoId = DB::table('sec_permisos')->where('code', self::PERMISO)->value('id');

            if ($permisoId !== null) {
                DB::table('sec_rol_permisos')->where('permiso_id', $permisoId)->delete();
                DB::table('sec_permisos')->where('id', $permisoId)->delete();
            }
        }

        Schema::dropIfExists('sec_cuentas_revision');
    }
};
