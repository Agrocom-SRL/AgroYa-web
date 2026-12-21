<?php

use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Migración `unifica_los_permisos_de_verificacion` (ADR 0096, F4; `docs/diseno/reorganizacion-panel.md` §4.2): contra
 * una base YA SEMBRADA con los permisos viejos (`proveedores.documento.*`, `flota.dron.revisar_foto`), verifica que:
 *
 *   1. Un rol con un subconjunto PARCIAL de los permisos viejos conserva exactamente ese subconjunto, traducido a los
 *      nuevos códigos — ni gana ni pierde nada.
 *   2. Un rol con todos los viejos (el administrador) termina con todos los nuevos, incluido `verificacion.foto_dron.ver`
 *      (sin equivalente viejo).
 *   3. Los permisos viejos y sus otorgamientos quedan dados de baja (soft delete).
 *   4. Los ítems de menú de Verificación quedan repuntados al permiso nuevo.
 *   5. `down()` deshace el camino: cada rol recupera el acceso viejo exacto, los menús vuelven y los nuevos se retiran.
 */

uses(TestCase::class);

/** @return list<string> códigos de los permisos VIVOS de un rol, ordenados. */
function permisosVivosDelRol(int $rolId): array
{
    return DB::table('sec_rol_permisos as rp')
        ->join('sec_permisos as p', 'p.id', '=', 'rp.permiso_id')
        ->where('rp.rol_id', $rolId)
        ->whereNull('rp.deleted_at')
        ->whereNull('p.deleted_at')
        ->orderBy('p.code')
        ->pluck('p.code')
        ->all();
}

function permisoVerifId(string $code): ?int
{
    return DB::table('sec_permisos')->where('code', $code)->whereNull('deleted_at')->value('id');
}

function crearRolConPermisos(string $nombre, array $codigos): int
{
    $ahora = now();
    $rolId = DB::table('sec_roles')->insertGetId([
        'name' => $nombre, 'description' => $nombre, 'state' => true, 'ambito' => 'panel', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    foreach ($codigos as $codigo) {
        $permisoId = DB::table('sec_permisos')->where('code', $codigo)->value('id')
            ?? DB::table('sec_permisos')->insertGetId([
                'code' => $codigo, 'description' => $codigo, 'state' => true, 'ambito' => 'panel', 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);

        DB::table('sec_rol_permisos')->insert([
            'rol_id' => $rolId, 'permiso_id' => $permisoId, 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
    }

    return $rolId;
}

function crearItemDeMenu(string $etiqueta, string $codigoPermiso): void
{
    $ahora = now();
    $permisoId = DB::table('sec_permisos')->where('code', $codigoPermiso)->value('id');

    DB::table('sec_menus')->insert([
        'label' => $etiqueta, 'icono' => 'folder_open', 'ruta' => null, 'padre_id' => null, 'orden' => 1,
        'permiso_id' => $permisoId, 'descripcion' => null, 'requiere_persona' => false,
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

/** Carga (de nuevo cada vez: son clases anónimas) la migración de la fase F4. */
function migracionDeVerificacion(): object
{
    $archivos = glob(database_path('migrations/*_unifica_los_permisos_de_verificacion.php')) ?: [];

    if (count($archivos) !== 1) {
        throw new RuntimeException('Se esperaba exactamente una migración unifica_los_permisos_de_verificacion.');
    }

    return require $archivos[0];
}

/** Siembra una base COMO SI YA ESTUVIERA EN PRODUCCIÓN con los permisos viejos, antes de esta fase. */
function sembrarBaseVieja(): array
{
    Esquema::migrar([
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_menus_table',
    ]);

    foreach (['sec_menus', 'sec_rol_permisos', 'sec_permisos', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $administradorId = crearRolConPermisos('administrador', [
        'proveedores.documento.ver',
        'proveedores.documento.descargar',
        'proveedores.documento.eliminar',
        'proveedores.documento.cargar_oficina',
        'proveedores.documento.revisar',
        'flota.dron.ver',
        'flota.dron.revisar_foto',
    ]);

    // Un rol creado a mano con un subconjunto PARCIAL: solo ve documentos y drones, nunca revisa nada.
    $parcialId = crearRolConPermisos('atencion_clientes', [
        'proveedores.documento.ver',
        'flota.dron.ver',
    ]);

    crearItemDeMenu('menu.verificacion.items.documentos', 'proveedores.documento.ver');
    crearItemDeMenu('menu.verificacion.items.fotos_de_drones', 'flota.dron.ver');

    return [$administradorId, $parcialId];
}

test('up() traduce el acceso viejo al nuevo sin que ningún rol gane ni pierda nada', function () {
    [$administradorId, $parcialId] = sembrarBaseVieja();

    migracionDeVerificacion()->up();

    expect(permisosVivosDelRol($administradorId))->toBe([
        'flota.dron.ver',
        'verificacion.documento.cargar_oficina',
        'verificacion.documento.descargar',
        'verificacion.documento.eliminar',
        'verificacion.documento.revisar',
        'verificacion.documento.ver',
        'verificacion.foto_dron.revisar',
        'verificacion.foto_dron.ver',
    ]);

    // El parcial solo veía documentos y drones: sigue sin revisar, descargar ni eliminar nada.
    expect(permisosVivosDelRol($parcialId))->toBe([
        'flota.dron.ver',
        'verificacion.documento.ver',
        'verificacion.foto_dron.ver',
    ]);
});

test('up() da de baja los permisos viejos y repunta los menús de Verificación', function () {
    sembrarBaseVieja();

    migracionDeVerificacion()->up();

    foreach ([
        'proveedores.documento.ver',
        'proveedores.documento.descargar',
        'proveedores.documento.eliminar',
        'proveedores.documento.cargar_oficina',
        'proveedores.documento.revisar',
        'flota.dron.revisar_foto',
    ] as $codigoViejo) {
        expect(DB::table('sec_permisos')->where('code', $codigoViejo)->whereNull('deleted_at')->exists())->toBeFalse()
            ->and(DB::table('sec_permisos')->where('code', $codigoViejo)->whereNotNull('deleted_at')->exists())->toBeTrue();
    }

    // `flota.dron.ver` no es parte de la unificación: sigue vivo tal cual.
    expect(DB::table('sec_permisos')->where('code', 'flota.dron.ver')->whereNull('deleted_at')->exists())->toBeTrue();

    $documentosMenu = DB::table('sec_menus')->where('label', 'menu.verificacion.items.documentos')->first();
    $fotosMenu = DB::table('sec_menus')->where('label', 'menu.verificacion.items.fotos_de_drones')->first();

    expect($documentosMenu->permiso_id)->toBe(permisoVerifId('verificacion.documento.ver'))
        ->and($fotosMenu->permiso_id)->toBe(permisoVerifId('verificacion.foto_dron.ver'));
});

test('down() devuelve a cada rol exactamente su acceso viejo y retira los nuevos, incluido foto_dron.ver', function () {
    [$administradorId, $parcialId] = sembrarBaseVieja();

    $migracion = migracionDeVerificacion();
    $migracion->up();
    $migracion->down();

    expect(permisosVivosDelRol($administradorId))->toBe([
        'flota.dron.revisar_foto',
        'flota.dron.ver',
        'proveedores.documento.cargar_oficina',
        'proveedores.documento.descargar',
        'proveedores.documento.eliminar',
        'proveedores.documento.revisar',
        'proveedores.documento.ver',
    ]);

    expect(permisosVivosDelRol($parcialId))->toBe([
        'flota.dron.ver',
        'proveedores.documento.ver',
    ]);

    foreach ([
        'verificacion.documento.ver',
        'verificacion.documento.descargar',
        'verificacion.documento.eliminar',
        'verificacion.documento.cargar_oficina',
        'verificacion.documento.revisar',
        'verificacion.foto_dron.revisar',
        'verificacion.foto_dron.ver',
    ] as $codigoNuevo) {
        expect(DB::table('sec_permisos')->where('code', $codigoNuevo)->whereNull('deleted_at')->exists())->toBeFalse();
    }

    $documentosMenu = DB::table('sec_menus')->where('label', 'menu.verificacion.items.documentos')->first();
    $fotosMenu = DB::table('sec_menus')->where('label', 'menu.verificacion.items.fotos_de_drones')->first();

    expect($documentosMenu->permiso_id)->toBe(permisoVerifId('proveedores.documento.ver'))
        ->and($fotosMenu->permiso_id)->toBe(permisoVerifId('flota.dron.ver'));
});

test('up() es idempotente: correrla dos veces no duplica otorgamientos ni rompe nada', function () {
    [$administradorId] = sembrarBaseVieja();

    $migracion = migracionDeVerificacion();
    $migracion->up();
    $migracion->up();

    expect(permisosVivosDelRol($administradorId))->toBe([
        'flota.dron.ver',
        'verificacion.documento.cargar_oficina',
        'verificacion.documento.descargar',
        'verificacion.documento.eliminar',
        'verificacion.documento.revisar',
        'verificacion.documento.ver',
        'verificacion.foto_dron.revisar',
        'verificacion.foto_dron.ver',
    ]);
});

test('en un catálogo vacío (sin roles ni otorgamientos) up() y down() no fabrican otorgamientos ni rompen', function () {
    Esquema::migrar([
        'create_sec_roles_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_menus_table',
    ]);

    foreach (['sec_menus', 'sec_rol_permisos', 'sec_permisos', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $migracion = migracionDeVerificacion();
    $migracion->up();

    // Sin ningún rol que copiar, no se fabrica ningún otorgamiento; el catálogo queda sembrado igual (como el
    // resto de migraciones de catálogo), y `SeguridadSeeder` no lo duplica después (`firstOrCreate`).
    expect(DB::table('sec_rol_permisos')->count())->toBe(0)
        ->and(DB::table('sec_permisos')->whereNull('deleted_at')->pluck('code')->sort()->values()->all())->toBe([
            'verificacion.documento.cargar_oficina',
            'verificacion.documento.descargar',
            'verificacion.documento.eliminar',
            'verificacion.documento.revisar',
            'verificacion.documento.ver',
            'verificacion.foto_dron.revisar',
            'verificacion.foto_dron.ver',
        ]);

    $migracion->down();

    expect(DB::table('sec_rol_permisos')->count())->toBe(0)
        ->and(DB::table('sec_permisos')->whereNull('deleted_at')->pluck('code')->sort()->values()->all())->toBe([
            'flota.dron.revisar_foto',
            'proveedores.documento.cargar_oficina',
            'proveedores.documento.descargar',
            'proveedores.documento.eliminar',
            'proveedores.documento.revisar',
            'proveedores.documento.ver',
        ]);
});
