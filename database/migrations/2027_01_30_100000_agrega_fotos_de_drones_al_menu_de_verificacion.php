<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Agrega «Fotos de drones» a Verificación en `sec_menus` (ADR 0096, F2b), entre Documentos y Cambios de datos, que pasa al
 * orden 3. `SecMenuSeeder` también lo siembra, pero producción no vuelve a sembrar: esta migración lo deja en las bases ya
 * sembradas. Idempotente; si Verificación no existe todavía (base vacía) no hace nada y lo siembra el seeder. `down()` da de
 * baja el ítem (invariante 8) y devuelve Cambios de datos al orden 2.
 */
return new class extends Migration
{
    private const string ETIQUETA = 'menu.verificacion.items.fotos_de_drones';

    private const string CAMBIOS = 'menu.verificacion.items.cambios_de_datos';

    public function up(): void
    {
        $padre = $this->verificacion();

        if ($padre === null) {
            return;
        }

        $existente = DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::ETIQUETA)->first();

        if ($existente === null) {
            DB::table('sec_menus')->insert([
                'label' => self::ETIQUETA,
                'icono' => 'photo_library',
                'ruta' => 'panel.verificacion.fotos-de-drones.index',
                'padre_id' => $padre,
                'orden' => 2,
                'permiso_id' => DB::table('sec_permisos')->where('code', 'flota.dron.ver')->value('id'),
                'requiere_persona' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } elseif ($existente->deleted_at !== null) {
            DB::table('sec_menus')->where('id', $existente->id)->update(['deleted_at' => null, 'orden' => 2, 'updated_at' => now()]);
        }

        DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::CAMBIOS)->update(['orden' => 3, 'updated_at' => now()]);
    }

    public function down(): void
    {
        $padre = $this->verificacion();

        if ($padre === null) {
            return;
        }

        DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::ETIQUETA)->whereNull('deleted_at')
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
        DB::table('sec_menus')->where('padre_id', $padre)->where('label', self::CAMBIOS)->update(['orden' => 2, 'updated_at' => now()]);
    }

    private function verificacion(): ?int
    {
        $id = DB::table('sec_menus')->whereNull('padre_id')->where('label', 'menu.verificacion.label')->whereNull('deleted_at')->value('id');

        return $id === null ? null : (int) $id;
    }
};
