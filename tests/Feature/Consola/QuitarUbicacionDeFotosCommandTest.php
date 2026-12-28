<?php

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\DetectorDeUbicacion;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Flota\Aplicacion\GestionarFotosDeDron;
use App\Dominios\Flota\Dominio\Excepciones\OperacionDeFlotaInvalida;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\Soporte\FotoConUbicacion;

/*
 * `medios:quitar-ubicacion` (ADR 0107): por defecto solo cuenta; con `--aplicar` deja la foto limpia sin perder nunca el
 * original a mitad de camino, y volver a correrlo retoma. Se prueba con las fotos del dron y con la de perfil.
 */

beforeEach(function () {
    Storage::fake('local');
    config(['medios.disco' => 'local']);
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_prv_proveedores_table', 'create_flo_drones_table', 'create_flo_dron_fotos_table']);
    DB::table('flo_dron_fotos')->delete();
    DB::table('sec_usuarios')->delete();
});

function ubicacionFoto(string $ruta, ?string $contenido = null, bool $borrada = false): int
{
    Storage::disk('local')->put($ruta, $contenido ?? FotoConUbicacion::jpg());

    return DB::table('flo_dron_fotos')->insertGetId([
        'dron_id' => 1, 'archivo' => $ruta, 'estado' => 'aprobada', 'created_at' => now(), 'updated_at' => now(), 'deleted_at' => $borrada ? now() : null,
    ]);
}

function ubicacionLimpiaJpg(): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor(10, 10));

    return (string) ob_get_clean();
}

function ubicacionRuta(int $id): string
{
    return (string) DB::table('flo_dron_fotos')->where('id', $id)->value('archivo');
}

test('sin --aplicar cuenta por tipo y no escribe nada', function () {
    ubicacionFoto('drones/1/fotos/a.jpg');
    ubicacionFoto('drones/1/fotos/b.jpg', ubicacionLimpiaJpg());
    ubicacionFoto('drones/1/fotos/c.jpg', borrada: true);
    $antes = [DB::table('flo_dron_fotos')->get()->toJson(), Storage::disk('local')->allFiles()];

    $this->artisan('medios:quitar-ubicacion', ['--tipo' => 'dron'])
        ->expectsTable(['Tipo', 'Revisadas', 'Con ubicación', 'Limpiadas', 'Originales sobrantes', 'Sin archivo', 'Con error'], [['dron', 3, 2, 0, 0, 0, 0]])
        ->expectsOutputToContain('no se cambió nada')
        ->assertSuccessful();

    expect([DB::table('flo_dron_fotos')->get()->toJson(), Storage::disk('local')->allFiles()])->toBe($antes);
});

test('con --aplicar pide confirmar el respaldo y, sin ella, no toca nada', function () {
    $id = ubicacionFoto('drones/1/fotos/a.jpg');

    $this->artisan('medios:quitar-ubicacion', ['--aplicar' => true])
        ->expectsConfirmation('¿Ya respaldaste los archivos? El original con ubicación se borra y no se puede recuperar sin ese respaldo.', 'no')
        ->assertFailed();

    expect(ubicacionRuta($id))->toBe('drones/1/fotos/a.jpg');
});

test('con --aplicar limpia solo las que llevan ubicación, también las borradas, y regenera sus derivados', function () {
    $conUbicacion = ubicacionFoto('drones/1/fotos/a.jpg');
    $limpia = ubicacionFoto('drones/1/fotos/b.jpg', ubicacionLimpiaJpg());
    $borrada = ubicacionFoto('drones/1/fotos/c.jpg', borrada: true);
    Storage::disk('local')->put('drones/1/fotos/a.miniatura.webp', 'vieja');
    Storage::disk('local')->put('perfiles/5/p.jpg', FotoConUbicacion::jpg());
    DB::table('sec_usuarios')->insert(['id' => 5, 'name' => 'Ana', 'username' => 'ana', 'password' => 'x', 'type' => 'interno', 'state' => true, 'foto_perfil_ref' => 'perfiles/5/p.jpg', 'created_at' => now(), 'updated_at' => now()]);

    $this->artisan('medios:quitar-ubicacion', ['--aplicar' => true, '--force' => true])->assertSuccessful();

    expect(ubicacionRuta($conUbicacion))->toBe('drones/1/fotos/a-limpia.jpg')
        ->and(ubicacionRuta($limpia))->toBe('drones/1/fotos/b.jpg')
        ->and(ubicacionRuta($borrada))->toBe('drones/1/fotos/c-limpia.jpg')
        ->and(DB::table('sec_usuarios')->where('id', 5)->value('foto_perfil_ref'))->toBe('perfiles/5/p-limpia.jpg')
        ->and(app(AlmacenDeMedios::class)->derivado('drones/1/fotos/a-limpia.jpg', VarianteDeMedio::Miniatura))->not->toBeNull();
    Storage::disk('local')->assertMissing(['drones/1/fotos/a.jpg', 'drones/1/fotos/a.miniatura.webp', 'drones/1/fotos/c.jpg', 'perfiles/5/p.jpg']);

    foreach (Storage::disk('local')->allFiles() as $archivo) {
        expect(DetectorDeUbicacion::lleva((string) Storage::disk('local')->get($archivo)))->toBeFalse();
    }
});

test('retoma una corrida cortada antes o después de cambiar la base', function () {
    // Cortada antes: hay una copia a medias y la fila sigue en el original.
    $antes = ubicacionFoto('drones/1/fotos/a.jpg');
    Storage::disk('local')->put('drones/1/fotos/a-limpia.jpg', 'a medias');
    // Cortada después: la fila ya apunta a la copia y quedó el original.
    $despues = ubicacionFoto('drones/1/fotos/b-limpia.jpg', ubicacionLimpiaJpg());
    Storage::disk('local')->put('drones/1/fotos/b.jpg', FotoConUbicacion::jpg());

    $this->artisan('medios:quitar-ubicacion', ['--aplicar' => true, '--force' => true])->assertSuccessful();

    expect(ubicacionRuta($antes))->toBe('drones/1/fotos/a-limpia.jpg')
        ->and(getimagesizefromstring((string) Storage::disk('local')->get('drones/1/fotos/a-limpia.jpg')))->not->toBeFalse()
        ->and(ubicacionRuta($despues))->toBe('drones/1/fotos/b-limpia.jpg');
    Storage::disk('local')->assertMissing(['drones/1/fotos/a.jpg', 'drones/1/fotos/b.jpg']);
    Storage::disk('local')->assertExists('drones/1/fotos/b-limpia.jpg');
});

test('--limite limpia por partes y una foto que no se puede leer conserva su original', function () {
    $rota = ubicacionFoto('drones/1/fotos/a.jpg', 'GPSLatitude y nada más');
    $primera = ubicacionFoto('drones/1/fotos/b.jpg');
    $segunda = ubicacionFoto('drones/1/fotos/c.jpg');

    $this->artisan('medios:quitar-ubicacion', ['--aplicar' => true, '--force' => true, '--limite' => 1])->assertFailed();
    expect(ubicacionRuta($rota))->toBe('drones/1/fotos/a.jpg')
        ->and(ubicacionRuta($primera))->toBe('drones/1/fotos/b-limpia.jpg')
        ->and(ubicacionRuta($segunda))->toBe('drones/1/fotos/c.jpg');
    Storage::disk('local')->assertExists('drones/1/fotos/a.jpg');

    $this->artisan('medios:quitar-ubicacion', ['--aplicar' => true, '--force' => true, '--limite' => 1])->assertFailed();
    expect(ubicacionRuta($segunda))->toBe('drones/1/fotos/c-limpia.jpg');
});

test('la foto del dron subida por el panel se guarda sin ubicación; un PDF se rechaza', function () {
    DB::table('flo_drones')->delete();
    DB::table('flo_drones')->insert(['id' => 1, 'dueno_proveedor_id' => 1, 'operador_proveedor_id' => 1, 'marca' => 'DJI', 'modelo' => 'T40', 'capacidad_tanque_l' => '40.00', 'estado' => 'pendiente', 'origen' => 'externo', 'created_at' => now(), 'updated_at' => now()]);
    $fotos = app(GestionarFotosDeDron::class);

    $foto = $fotos->subirDesdePanel(1, 1, FotoConUbicacion::subida());

    expect(DetectorDeUbicacion::lleva((string) Storage::disk('local')->get(ubicacionRuta($foto['id']))))->toBeFalse()
        ->and(fn () => $fotos->subirDesdePanel(1, 1, UploadedFile::fake()->createWithContent('l.pdf', "%PDF-1.4\n%fin")))->toThrow(OperacionDeFlotaInvalida::class);
});

test('el detector ve el GPS del EXIF y el del XMP, y no confunde un EXIF sin ubicación', function () {
    expect(DetectorDeUbicacion::lleva(FotoConUbicacion::tiff()))->toBeTrue()
        ->and(DetectorDeUbicacion::lleva('RIFF....WEBPEXIF'.FotoConUbicacion::tiff()))->toBeTrue()
        ->and(DetectorDeUbicacion::lleva('<exif:GPSLatitude>17,47.2S</exif:GPSLatitude>'))->toBeTrue()
        ->and(DetectorDeUbicacion::lleva(FotoConUbicacion::tiff(conGps: false)))->toBeFalse()
        ->and(DetectorDeUbicacion::lleva("II*\0\xFF\xFF\xFF\xFF"))->toBeFalse()
        ->and(DetectorDeUbicacion::lleva(''))->toBeFalse();
});
