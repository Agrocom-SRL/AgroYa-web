<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Da de baja (soft delete, invariante 8) la entrada «Cuentas sin celular verificado» de Sistema en `sec_menus`.
 * La página nació con la entrada por celular (ADR 0082 y 0086); con el acceso solo por código de correo (ADR 0089)
 * el celular ya no se verifica, y la página, su ruta y su código ya no existen. `SecMenuSeeder` también la retira,
 * pero producción no vuelve a sembrar: esta migración limpia las bases ya sembradas.
 *
 * El menú no tiene relación propia con los roles (cada fila apunta a un permiso por `permiso_id`), y el permiso que
 * usaba, `seguridad.configuracion.ver`, sigue vigente para Configuración: no se toca. Idempotente: solo marca las
 * filas vivas. `down()` la devuelve a la vida, aunque su ruta ya no exista.
 */
return new class extends Migration
{
    private const ETIQUETA = 'menu.sistema.items.informe_cuentas_sin_telefono';

    public function up(): void
    {
        DB::table('sec_menus')
            ->where('label', self::ETIQUETA)
            ->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('sec_menus')
            ->where('label', self::ETIQUETA)
            ->whereNotNull('deleted_at')
            ->update(['deleted_at' => null, 'updated_at' => now()]);
    }
};
