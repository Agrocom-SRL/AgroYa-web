<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Unifica los permisos de verificación (ADR 0096, F4; `docs/diseno/reorganizacion-panel.md` §4.2):
 * `proveedores.documento.{ver,revisar,descargar,eliminar,cargar_oficina}` pasan a `verificacion.documento.*`, y
 * `flota.dron.revisar_foto` se unifica con `verificacion.foto_dron.revisar` (un solo permiso rige la bandeja de
 * Verificación y el botón de la ficha del dron). Se agrega además `verificacion.foto_dron.ver`, sin equivalente
 * viejo: lo recibe todo rol vivo que ya tuviera `flota.dron.ver` o `flota.dron.revisar_foto`.
 *
 * Por cada par, primero asegura el permiso nuevo y COPIA los otorgamientos vivos de `sec_rol_permisos` del viejo al
 * nuevo (sin duplicar una fila ya viva), y recién después da de baja (soft delete) el permiso viejo y sus
 * otorgamientos: ningún rol pierde acceso en el camino. También repunta `sec_menus.permiso_id` de los ítems
 * «Documentos» y «Fotos de drones» de Verificación. `SeguridadSeeder` siembra el mismo catálogo nuevo, pero
 * producción no vuelve a sembrar: esta migración ajusta las bases ya sembradas. Idempotente en los dos sentidos;
 * `down()` deshace el camino (restaura los permisos viejos con sus otorgamientos, repunta los menús y retira los
 * nuevos, incluido `verificacion.foto_dron.ver`).
 */
return new class extends Migration
{
    /** Pares viejo → nuevo, con copia directa de otorgamientos. */
    private const RENOMBRADOS = [
        'proveedores.documento.ver' => 'verificacion.documento.ver',
        'proveedores.documento.descargar' => 'verificacion.documento.descargar',
        'proveedores.documento.eliminar' => 'verificacion.documento.eliminar',
        'proveedores.documento.cargar_oficina' => 'verificacion.documento.cargar_oficina',
        'proveedores.documento.revisar' => 'verificacion.documento.revisar',
        'flota.dron.revisar_foto' => 'verificacion.foto_dron.revisar',
    ];

    /** Sin equivalente viejo: se otorga a todo rol vivo que ya viera drones o revisara sus fotos. */
    private const string PERMISO_FOTO_VER = 'verificacion.foto_dron.ver';

    private const array ORIGEN_FOTO_VER = ['flota.dron.ver', 'flota.dron.revisar_foto'];

    /** @var array<string, string> code => description, de los dos lados (para crear o restaurar). */
    private const DESCRIPCIONES = [
        'verificacion.documento.ver' => 'Ver los documentos por revisar y abrir su archivo en el visor (acceso restringido; cada apertura del original queda en la bitácora)',
        'verificacion.documento.descargar' => 'Descargar el ORIGINAL de un documento (queda en la bitácora: quién, qué y cuándo)',
        'verificacion.documento.eliminar' => 'Eliminar un documento, con motivo (borrado lógico: se retira el archivo y queda constancia en la bitácora de quién y cuándo, sin el contenido)',
        'verificacion.documento.cargar_oficina' => 'Subir desde la oficina los documentos de identidad de un cliente, operador o proveedor (quedan marcados como subidos por la oficina)',
        'verificacion.documento.revisar' => 'Aprobar o rechazar un documento, con motivo en el rechazo',
        'verificacion.foto_dron.revisar' => 'Aprobar o rechazar las fotos de un dron, con motivo en el rechazo',
        'verificacion.foto_dron.ver' => 'Ver la bandeja de fotos de drones que esperan revisión',
        'proveedores.documento.ver' => 'Ver los documentos por revisar y abrir su archivo en el visor (acceso restringido; cada apertura del original queda en la bitácora)',
        'proveedores.documento.descargar' => 'Descargar el ORIGINAL de un documento (queda en la bitácora: quién, qué y cuándo)',
        'proveedores.documento.eliminar' => 'Eliminar un documento, con motivo (borrado lógico: se retira el archivo y queda constancia en la bitácora de quién y cuándo, sin el contenido)',
        'proveedores.documento.cargar_oficina' => 'Subir desde la oficina los documentos de identidad de un cliente, operador o proveedor (quedan marcados como subidos por la oficina)',
        'proveedores.documento.revisar' => 'Aprobar o rechazar un documento, con motivo en el rechazo',
        'flota.dron.revisar_foto' => 'Aprobar o rechazar las fotos de un dron, con motivo en el rechazo',
    ];

    /** Ítem de menú → permiso que lo gatea, de cada lado. */
    private const MENUS = [
        'menu.verificacion.items.documentos' => ['verificacion.documento.ver', 'proveedores.documento.ver'],
        'menu.verificacion.items.fotos_de_drones' => [self::PERMISO_FOTO_VER, 'flota.dron.ver'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        foreach (self::RENOMBRADOS as $viejo => $nuevo) {
            $this->copiarOtorgamientos($viejo, $this->asegurarPermiso($nuevo));
        }

        $this->otorgarATodoRolCon(self::ORIGEN_FOTO_VER, $this->asegurarPermiso(self::PERMISO_FOTO_VER));

        foreach (self::MENUS as $etiqueta => [$nuevo]) {
            $this->repuntarMenu($etiqueta, $nuevo);
        }

        foreach (array_keys(self::RENOMBRADOS) as $viejo) {
            $this->retirarPermiso($viejo);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('sec_permisos')) {
            return;
        }

        foreach (self::RENOMBRADOS as $viejo => $nuevo) {
            $this->copiarOtorgamientos($nuevo, $this->asegurarPermiso($viejo));
        }

        foreach (self::MENUS as $etiqueta => [, $viejo]) {
            $this->repuntarMenu($etiqueta, $viejo);
        }

        $this->retirarPermiso(self::PERMISO_FOTO_VER);

        foreach (self::RENOMBRADOS as $nuevo) {
            $this->retirarPermiso($nuevo);
        }
    }

    /** Crea el permiso si no existe, o lo restaura (con su descripción vigente) si estaba dado de baja. Devuelve su id. */
    private function asegurarPermiso(string $code): int
    {
        $fila = DB::table('sec_permisos')->where('code', $code)->first();

        if ($fila === null) {
            return DB::table('sec_permisos')->insertGetId([
                'code' => $code,
                'description' => self::DESCRIPCIONES[$code],
                'state' => true,
                'ambito' => 'panel',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if ($fila->deleted_at !== null) {
            DB::table('sec_permisos')->where('id', $fila->id)->update([
                'description' => self::DESCRIPCIONES[$code],
                'state' => true,
                'deleted_at' => null,
                'updated_at' => now(),
            ]);
        }

        return (int) $fila->id;
    }

    /** Copia cada otorgamiento vivo de `$codigoOrigen` al permiso `$permisoDestinoId`, sin duplicar una fila ya viva. */
    private function copiarOtorgamientos(string $codigoOrigen, int $permisoDestinoId): void
    {
        $origenId = DB::table('sec_permisos')->where('code', $codigoOrigen)->whereNull('deleted_at')->value('id');

        if ($origenId === null) {
            return;
        }

        $rolesConOrigen = DB::table('sec_rol_permisos')
            ->where('permiso_id', $origenId)
            ->whereNull('deleted_at')
            ->pluck('rol_id');

        foreach ($rolesConOrigen as $rolId) {
            $this->otorgarSiFalta((int) $rolId, $permisoDestinoId);
        }
    }

    /** Otorga `$permisoDestinoId` a todo rol vivo con al menos uno de `$codigosOrigen` vivo. */
    private function otorgarATodoRolCon(array $codigosOrigen, int $permisoDestinoId): void
    {
        $idsOrigen = DB::table('sec_permisos')->whereIn('code', $codigosOrigen)->whereNull('deleted_at')->pluck('id');

        if ($idsOrigen->isEmpty()) {
            return;
        }

        $roles = DB::table('sec_rol_permisos')
            ->whereIn('permiso_id', $idsOrigen)
            ->whereNull('deleted_at')
            ->distinct()
            ->pluck('rol_id');

        foreach ($roles as $rolId) {
            $this->otorgarSiFalta((int) $rolId, $permisoDestinoId);
        }
    }

    private function otorgarSiFalta(int $rolId, int $permisoId): void
    {
        $yaVivo = DB::table('sec_rol_permisos')
            ->where('rol_id', $rolId)
            ->where('permiso_id', $permisoId)
            ->whereNull('deleted_at')
            ->exists();

        if ($yaVivo) {
            return;
        }

        $trasheado = DB::table('sec_rol_permisos')
            ->where('rol_id', $rolId)
            ->where('permiso_id', $permisoId)
            ->whereNotNull('deleted_at')
            ->first();

        if ($trasheado !== null) {
            DB::table('sec_rol_permisos')->where('id', $trasheado->id)->update(['deleted_at' => null, 'updated_at' => now()]);

            return;
        }

        DB::table('sec_rol_permisos')->insert([
            'rol_id' => $rolId,
            'permiso_id' => $permisoId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Repunta el ítem de menú vivo con esa etiqueta al id vivo del permiso dado. */
    private function repuntarMenu(string $etiqueta, string $codigoPermiso): void
    {
        $permisoId = DB::table('sec_permisos')->where('code', $codigoPermiso)->whereNull('deleted_at')->value('id');

        if ($permisoId === null) {
            return;
        }

        DB::table('sec_menus')->where('label', $etiqueta)->whereNull('deleted_at')->update([
            'permiso_id' => $permisoId,
            'updated_at' => now(),
        ]);
    }

    /** Da de baja (soft delete) el permiso vivo y cada uno de sus otorgamientos vivos. Idempotente. */
    private function retirarPermiso(string $code): void
    {
        $permisoId = DB::table('sec_permisos')->where('code', $code)->whereNull('deleted_at')->value('id');

        if ($permisoId === null) {
            return;
        }

        DB::table('sec_rol_permisos')->where('permiso_id', $permisoId)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]);
        DB::table('sec_permisos')->where('id', $permisoId)->update(['deleted_at' => now(), 'updated_at' => now()]);
    }
};
