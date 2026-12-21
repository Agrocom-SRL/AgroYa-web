<?php

use Database\Seeders\Catalogo\SeguridadSeeder;

/*
 * Una migración que crea un permiso del panel solo se lo asigna al administrador si los
 * roles ya existen (bases en uso). En una base nueva los roles los siembra después
 * `SeguridadSeeder`, que da al administrador exactamente su catálogo `PERMISOS`: si el
 * permiso no está ahí, el administrador recibe 403 en la pantalla nueva (pasó con
 * `seguridad.legal.*`). Todo permiso de ámbito panel que cree una migración debe estar
 * en el catálogo o en `PERMISOS_RETIRADOS`.
 */

function constanteDeSeeder(string $nombre): array
{
    return (new ReflectionClassConstant(SeguridadSeeder::class, $nombre))->getValue();
}

it('todo permiso del panel creado por una migración está en el catálogo del seeder', function () {
    $conocidos = array_merge(array_keys(constanteDeSeeder('PERMISOS')), constanteDeSeeder('PERMISOS_RETIRADOS'));
    $faltan = [];

    foreach (glob(dirname(__DIR__, 3).'/database/migrations/*.php') as $archivo) {
        $codigo = file_get_contents($archivo);

        if (! str_contains($codigo, "'ambito' => 'panel'")) {
            continue;
        }

        preg_match_all("/'([a-z_]+\.[a-z_]+\.[a-z_]+)'\s*=>\s*'/", $codigo, $coincidencias);

        foreach ($coincidencias[1] as $permiso) {
            if (! in_array($permiso, $conocidos, true)) {
                $faltan[] = basename($archivo).': '.$permiso;
            }
        }
    }

    expect($faltan)->toBe([]);
});
