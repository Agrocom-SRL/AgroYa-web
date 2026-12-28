<?php

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Negociacion\Infraestructura\Broadcast\SolicitudCambio;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Aplicacion\EmitirTokenDispositivo;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Solicitudes\Aplicacion\EliminacionDeAvances;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\Soporte\Ubicaciones;

/*
 * Fotos del avance del trabajo (`/api/solicitudes/{id}/avances`, ADR 0104): las sube el proveedor adjudicado con el trabajo en
 * curso, las leen las dos partes también después de terminar, y nadie más. Tope, formatos, idempotencia, firma y avisos.
 */

beforeEach(function () {
    app()->setLocale('es');
    Storage::fake('local');
    Event::fake([AvisoDeNegociacion::class, EstadoDeSolicitudCambio::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table', 'create_sec_eliminaciones_table', 'create_sec_usuarios_table', 'create_sec_personas_table',
        'create_sec_usuario_preferencias_table', 'create_sec_roles_table', 'create_sec_permisos_table', 'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table', 'create_sec_tokens_dispositivo_table', 'create_ntf_dispositivos_table',
        'agrega_app_y_sesion_a_ntf_dispositivos', 'create_sol_clientes_table', 'create_sol_terrenos_table',
        'create_prv_proveedores_table', 'create_sol_solicitud_cambios_estado_table', ...Esquema::PENALIZACIONES,
    ]);
    Ubicaciones::sembrar();

    foreach (['plt_bitacoras', 'sol_solicitud_avances', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio', 'sol_terrenos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_rol_permisos', 'sec_permisos', 'sec_usuario_roles', 'sec_roles', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $this->ana = avanceCuenta('ana', 'cliente');
    $this->beto = avanceCuenta('beto', 'cliente');
    $this->titular = avanceCuenta('titular', 'proveedor');
    $this->operador = avanceCuenta('operador', 'proveedor');
    $this->ajeno = avanceCuenta('ajeno', 'proveedor');

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, $this->titular->id, 'tercero', 'Proveedor Siete', 'aprobado'),
            8 => new DatosProveedor(8, $this->ajeno->id, 'tercero', 'Proveedor Ocho', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, $this->operador->id, 'Operador Pedro', 'aprobado')],
    ));

    $this->clienteId = DB::table('sol_clientes')->insertGetId(['usuario_id' => $this->ana->id, 'tipo' => 'persona', 'razon_social' => 'Ana', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('sol_clientes')->insert(['usuario_id' => $this->beto->id, 'tipo' => 'persona', 'razon_social' => 'Beto', 'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now()]);
    $this->solicitud = avanceSolicitud($this->clienteId, 'adjudicada');
});

function avanceCuenta(string $nombre, string $tipo): SecUser
{
    $codigo = $tipo === 'cliente' ? 'solicitudes.solicitud.gestionar' : 'negociacion.oferta.proveedor';
    $rolNombre = $tipo === 'cliente' ? 'cliente' : 'operador';
    $marcas = ['created_at' => now(), 'updated_at' => now()];
    $rol = DB::table('sec_roles')->where('name', $rolNombre)->value('id');

    if ($rol === null) {
        $rol = DB::table('sec_roles')->insertGetId(['name' => $rolNombre, 'description' => $rolNombre, 'ambito' => 'app', 'state' => true, ...$marcas]);
        $permiso = DB::table('sec_permisos')->insertGetId(['code' => $codigo, 'description' => $codigo, 'ambito' => 'app', 'state' => true, ...$marcas]);
        DB::table('sec_rol_permisos')->insert(['rol_id' => $rol, 'permiso_id' => $permiso, ...$marcas]);
    }

    $id = DB::table('sec_usuarios')->insertGetId(['name' => ucfirst($nombre), 'username' => $nombre, 'password' => bcrypt('Clave1234'), 'type' => 'interno', 'tipo_cuenta' => $tipo, 'state' => true, ...$marcas]);
    DB::table('sec_usuario_roles')->insert(['usuario_id' => $id, 'rol_id' => $rol, ...$marcas]);

    return SecUser::query()->findOrFail($id);
}

function avanceSolicitud(int $clienteId, string $estado): int
{
    $terreno = DB::table('sol_terrenos')->insertGetId(['cliente_id' => $clienteId, 'nombre' => 'La Esperanza', 'hectareas' => '100.0000', 'acceso_dificil' => false, 'created_at' => now(), 'updated_at' => now()]);

    return DB::table('sol_solicitudes_servicio')->insertGetId([
        'uuid_cliente' => (string) Str::uuid(), 'cliente_id' => $clienteId, 'terreno_id' => $terreno, 'tipo_aplicacion' => 'herbicida',
        'hectareas_solicitadas' => '80.0000', 'cultivo' => 'Soya', 'producto_indicado' => 'Glifosato', 'aporta_producto' => 'cliente',
        'precio_ha_acordado' => '100.0000', 'estado' => $estado, 'proveedor_id' => 7, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function avanceComo(SecUser $cuenta): mixed
{
    return comoDispositivo((string) app(EmitirTokenDispositivo::class)->ejecutar($cuenta, (string) Str::uuid())->tokenPlano);
}

/** @param  array<string, mixed>  $cambios */
function avanceSubir(SecUser $cuenta, int $solicitud, array $cambios = []): TestResponse
{
    return avanceComo($cuenta)->post("/api/solicitudes/{$solicitud}/avances", [
        'uuid_cliente' => (string) Str::uuid(), 'archivo' => UploadedFile::fake()->image('avance.jpg', 60, 60), ...$cambios,
    ], ['Accept' => 'application/json']);
}

/** @return list<AvisoDeNegociacion> */
function avanceAvisos(): array
{
    return Event::dispatched(AvisoDeNegociacion::class)->map(fn (array $llamada): AvisoDeNegociacion => $llamada[0])->values()->all();
}

test('el titular y el operador suben fotos con comentario opcional; el cliente las ve con URL firmada', function (string $estado) {
    DB::table('sol_solicitudes_servicio')->where('id', $this->solicitud)->update(['estado' => $estado]);

    $primera = avanceSubir($this->titular, $this->solicitud, ['comentario' => '  Terminamos el lote norte.  '])->assertCreated()->json('avance');
    $segunda = avanceSubir($this->operador, $this->solicitud)->assertCreated()->json('avance');

    expect($primera)->toMatchArray(['comentario' => 'Terminamos el lote norte.', 'propio' => true, 'puede_quitar' => true])
        ->and($segunda['comentario'])->toBeNull();

    $lista = avanceComo($this->ana)->getJson("/api/solicitudes/{$this->solicitud}/avances")->assertOk()->json();

    expect(array_column($lista['avances'], 'id'))->toBe([$segunda['id'], $primera['id']])
        ->and(array_unique(array_column($lista['avances'], 'propio')))->toBe([false])
        ->and(array_unique(array_column($lista['avances'], 'puede_quitar')))->toBe([false])
        ->and($lista['puede_subir'])->toBeFalse()
        ->and($lista['maximo'])->toBe(20);

    $this->get($lista['avances'][0]['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get($lista['avances'][0]['url_miniatura'])->assertOk();
})->with(['adjudicada', 'en_ejecucion']);

test('sin firma, con la firma alterada o vencida no se entrega la foto', function () {
    $avance = avanceSubir($this->titular, $this->solicitud)->json('avance');

    $this->getJson("/api/solicitudes/avances/{$avance['id']}/archivo")->assertForbidden();
    $this->getJson($avance['url'].'&variante=media')->assertForbidden();
    $this->travel(16)->minutes();
    $this->getJson($avance['url'])->assertForbidden();
});

test('para una cuenta ajena el trabajo no existe, y el cliente no sube ni quita', function () {
    $avance = avanceSubir($this->titular, $this->solicitud)->json('avance');
    $ruta = "/api/solicitudes/{$this->solicitud}/avances";

    avanceComo($this->beto)->getJson($ruta)->assertNotFound();
    avanceComo($this->ajeno)->getJson($ruta)->assertNotFound();
    avanceComo($this->ajeno)->deleteJson("{$ruta}/{$avance['id']}")->assertNotFound();
    avanceSubir($this->ajeno, $this->solicitud)->assertNotFound();
    avanceSubir($this->titular, 999999)->assertNotFound();

    avanceSubir($this->ana, $this->solicitud)->assertForbidden();
    avanceComo($this->ana)->deleteJson("{$ruta}/{$avance['id']}")->assertForbidden();

    expect(DB::table('sol_solicitud_avances')->whereNull('deleted_at')->count())->toBe(1);
});

test('sin token no se lista, sube ni quita', function () {
    $this->getJson("/api/solicitudes/{$this->solicitud}/avances")->assertUnauthorized();
    $this->postJson("/api/solicitudes/{$this->solicitud}/avances")->assertUnauthorized();
    $this->deleteJson("/api/solicitudes/{$this->solicitud}/avances/1")->assertUnauthorized();
});

test('fuera de curso responde 409 y no guarda nada', function (string $estado) {
    $solicitud = avanceSolicitud($this->clienteId, $estado);

    avanceSubir($this->titular, $solicitud)->assertConflict()->assertJsonPath('codigo', 'estado_no_permite_avances');

    expect(DB::table('sol_solicitud_avances')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with(['finalizada', 'calificada', 'en_reclamo', 'cancelada']);

test('después de finalizar las dos partes siguen leyendo, pero no se sube ni se quita', function () {
    $avance = avanceSubir($this->titular, $this->solicitud)->json('avance');
    DB::table('sol_solicitudes_servicio')->where('id', $this->solicitud)->update(['estado' => 'finalizada']);
    $ruta = "/api/solicitudes/{$this->solicitud}/avances";

    avanceComo($this->ana)->getJson($ruta)->assertOk()->assertJsonCount(1, 'avances');
    avanceComo($this->titular)->getJson($ruta)->assertOk()->assertJsonPath('puede_subir', false)->assertJsonPath('avances.0.puede_quitar', false);
    avanceComo($this->titular)->deleteJson("{$ruta}/{$avance['id']}")->assertConflict()->assertJsonPath('codigo', 'estado_no_permite_avances');
});

test('el reintento del mismo uuid devuelve la misma foto, también después de finalizar; el de otra cuenta se rechaza', function () {
    $uuid = (string) Str::uuid();
    $primera = avanceSubir($this->titular, $this->solicitud, ['uuid_cliente' => $uuid])->assertCreated()->json('avance');
    avanceSubir($this->titular, $this->solicitud, ['uuid_cliente' => $uuid])->assertOk()->assertJsonPath('avance.id', $primera['id']);
    avanceSubir($this->operador, $this->solicitud, ['uuid_cliente' => $uuid])->assertUnprocessable()->assertJsonValidationErrors('uuid_cliente');

    DB::table('sol_solicitudes_servicio')->where('id', $this->solicitud)->update(['estado' => 'finalizada']);
    avanceSubir($this->titular, $this->solicitud, ['uuid_cliente' => $uuid])->assertOk();

    expect(DB::table('sol_solicitud_avances')->count())->toBe(1)
        ->and(Storage::disk('local')->exists("servicios/{$this->solicitud}/avances/{$uuid}.jpg"))->toBeTrue();
});

test('el tope por trabajo sale de la configuración y quitar una libera el lugar', function () {
    config(['medios.limites.por_entidad.trabajo_avances' => 2]);
    $primera = avanceSubir($this->titular, $this->solicitud)->assertCreated()->json('avance');
    avanceSubir($this->titular, $this->solicitud)->assertCreated();
    avanceSubir($this->titular, $this->solicitud)->assertUnprocessable()->assertJsonValidationErrors('archivo');
    avanceComo($this->titular)->getJson("/api/solicitudes/{$this->solicitud}/avances")->assertJsonPath('puede_subir', false)->assertJsonPath('maximo', 2);

    avanceComo($this->titular)->deleteJson("/api/solicitudes/{$this->solicitud}/avances/{$primera['id']}")->assertNoContent();
    avanceSubir($this->titular, $this->solicitud)->assertCreated();
});

test('rechaza lo que no es imagen, lo muy pesado y un comentario largo', function () {
    config(['proveedores.documento_max_kb' => 100]);

    avanceSubir($this->titular, $this->solicitud, ['archivo' => UploadedFile::fake()->create('acta.pdf', 10, 'application/pdf')])->assertJsonValidationErrors('archivo');
    avanceSubir($this->titular, $this->solicitud, ['archivo' => UploadedFile::fake()->image('g.jpg')->size(101)])->assertJsonValidationErrors('archivo');
    avanceSubir($this->titular, $this->solicitud, ['comentario' => str_repeat('a', 281)])->assertJsonValidationErrors('comentario');
    avanceSubir($this->titular, $this->solicitud, ['uuid_cliente' => 'x'])->assertJsonValidationErrors('uuid_cliente');

    expect(DB::table('sol_solicitud_avances')->count())->toBe(0);
});

test('quitar borra el archivo y sus derivados, solo la propia, y su uuid no se reutiliza', function () {
    $uuid = (string) Str::uuid();
    $avance = avanceSubir($this->operador, $this->solicitud, ['uuid_cliente' => $uuid])->json('avance');
    $archivo = (string) DB::table('sol_solicitud_avances')->value('archivo');
    $miniatura = AlmacenDeMedios::rutaDeDerivado($archivo, VarianteDeMedio::Miniatura);
    Storage::disk('local')->put($miniatura, 'x');
    $ruta = "/api/solicitudes/{$this->solicitud}/avances/{$avance['id']}";

    avanceComo($this->titular)->deleteJson($ruta)->assertNotFound();
    Storage::disk('local')->assertExists($archivo);

    avanceComo($this->operador)->deleteJson($ruta)->assertNoContent();
    avanceComo($this->operador)->deleteJson($ruta)->assertNotFound();
    Storage::disk('local')->assertMissing([$archivo, $miniatura]);

    $this->getJson($avance['url'])->assertNotFound();
    avanceSubir($this->operador, $this->solicitud, ['uuid_cliente' => $uuid])->assertUnprocessable();
});

/** Un JPG de 60 x 40 con la cámara girada (orientación 6), GPS en el EXIF y otra vez la ubicación en el XMP. */
function avanceFotoConGps(): UploadedFile
{
    $lienzo = imagecreatetruecolor(60, 40);
    imagefilledrectangle($lienzo, 0, 0, 29, 39, (int) imagecolorallocate($lienzo, 220, 20, 20));
    imagefilledrectangle($lienzo, 30, 0, 59, 39, (int) imagecolorallocate($lienzo, 20, 20, 220));
    ob_start();
    imagejpeg($lienzo, null, 95);
    $jpg = (string) ob_get_clean();

    $entrada = fn (int $etiqueta, int $tipo, int $cuenta, string $valor): string => pack('vvV', $etiqueta, $tipo, $cuenta).str_pad($valor, 4, "\0");
    // TIFF: cabecera (8), IFD0 con orientación y puntero al GPS (30), IFD GPS con 4 entradas (54) y sus racionales.
    $grados = pack('V6', 17, 1, 47, 1, 1234, 100);
    $tiff = 'II'.pack('vV', 42, 8)
        .pack('v', 2).$entrada(0x0112, 3, 1, pack('v', 6)).$entrada(0x8825, 4, 1, pack('V', 38)).pack('V', 0)
        .pack('v', 4).$entrada(1, 2, 2, 'S').$entrada(2, 5, 3, pack('V', 92)).$entrada(3, 2, 2, 'W').$entrada(4, 5, 3, pack('V', 116)).pack('V', 0)
        .$grados.$grados;
    $segmento = fn (string $datos): string => "\xFF\xE1".pack('n', strlen($datos) + 2).$datos;
    $xmp = "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta xmlns:x=\"adobe:ns:meta/\"><exif:GPSLatitude>17,47.2S</exif:GPSLatitude></x:xmpmeta>";

    return UploadedFile::fake()->createWithContent('lote.jpg', substr($jpg, 0, 2).$segmento("Exif\0\0".$tiff).$segmento($xmp).substr($jpg, 2));
}

test('la foto se guarda y se entrega sin GPS ni otros metadatos, con la orientación aplicada', function () {
    $foto = avanceFotoConGps();
    $exif = exif_read_data($foto->getRealPath());
    expect($exif['Orientation'])->toBe(6)->and($exif)->toHaveKeys(['GPSLatitude', 'GPSLongitude']);

    $avance = avanceSubir($this->titular, $this->solicitud, ['archivo' => $foto])->assertCreated()->json('avance');

    $guardado = (string) Storage::disk('local')->get((string) DB::table('sol_solicitud_avances')->value('archivo'));
    $servido = $this->get($avance['url'])->assertOk()->streamedContent();

    expect($servido)->toBe($guardado)
        ->and($guardado)->not->toContain("Exif\0\0")->not->toContain('GPSLatitude')->not->toContain('xmpmeta')
        ->and(array_slice((array) getimagesizefromstring($guardado), 0, 2))->toBe([40, 60])
        ->and($avance['bytes'])->toBe(strlen($guardado))
        ->and(DB::table('sol_solicitud_avances')->value('hash'))->toBe(hash('sha256', $guardado));

    // Girada a la derecha: la mitad izquierda (roja) queda arriba.
    $imagen = imagecreatefromstring($guardado);
    $arriba = imagecolorsforindex($imagen, (int) imagecolorat($imagen, 20, 10));
    $abajo = imagecolorsforindex($imagen, (int) imagecolorat($imagen, 20, 50));
    expect($arriba['red'])->toBeGreaterThan($arriba['blue'])->and($abajo['blue'])->toBeGreaterThan($abajo['red']);
});

test('una foto que el servidor no puede limpiar se rechaza y no queda guardada', function () {
    $heic = UploadedFile::fake()->createWithContent('lote.heic', "\0\0\0\x18ftypheic\0\0\0\0mif1heic".str_repeat("\0", 64));

    avanceSubir($this->titular, $this->solicitud, ['archivo' => $heic])
        ->assertUnprocessable()
        ->assertJsonPath('errors.archivo.0', 'No pudimos procesar esta foto. Súbela en JPG o PNG.');

    expect(DB::table('sol_solicitud_avances')->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

test('un PNG conserva su formato y su transparencia', function () {
    $lienzo = imagecreatetruecolor(20, 20);
    imagealphablending($lienzo, false);
    imagesavealpha($lienzo, true);
    imagefill($lienzo, 0, 0, (int) imagecolorallocatealpha($lienzo, 0, 0, 0, 127));
    ob_start();
    imagepng($lienzo);

    avanceSubir($this->titular, $this->solicitud, ['archivo' => UploadedFile::fake()->createWithContent('lote.png', (string) ob_get_clean())])->assertCreated();

    $ruta = (string) DB::table('sol_solicitud_avances')->value('archivo');
    $imagen = imagecreatefromstring((string) Storage::disk('local')->get($ruta));
    expect($ruta)->toEndWith('.png')
        ->and(imagecolorsforindex($imagen, (int) imagecolorat($imagen, 5, 5))['alpha'])->toBe(127);
});

test('una tanda de fotos avisa al cliente una vez y cada cambio refresca a las dos partes', function () {
    $primera = avanceSubir($this->titular, $this->solicitud)->json('avance');
    $this->travel(10)->minutes();
    avanceSubir($this->titular, $this->solicitud)->assertCreated();
    avanceComo($this->titular)->deleteJson("/api/solicitudes/{$this->solicitud}/avances/{$primera['id']}")->assertNoContent();

    expect(avanceAvisos())->toHaveCount(1)
        ->and(avanceAvisos()[0]->tipo)->toBe('avance_registrado')
        ->and(avanceAvisos()[0]->usuarios)->toBe([$this->ana->id]);

    Event::assertDispatchedTimes(EstadoDeSolicitudCambio::class, 3);
    Event::assertDispatched(EstadoDeSolicitudCambio::class, fn (EstadoDeSolicitudCambio $e): bool => $e->tipo === 'avance_registrado'
        && collect($e->usuarios)->sort()->values()->all() === collect([$this->ana->id, $this->titular->id, $this->operador->id])->sort()->values()->all());

    $this->travel(21)->minutes();
    avanceSubir($this->titular, $this->solicitud)->assertCreated();
    expect(avanceAvisos())->toHaveCount(2);
});

test('el evento en vivo del avance va solo a las dos partes, no al canal de la solicitud', function () {
    $canales = array_map(fn ($canal): string => (string) $canal, (new SolicitudCambio(5, 'avance_registrado', 'adjudicada', false, [1, 2], now()->toIso8601String()))->broadcastOn());

    expect($canales)->toBe(['private-usuario.1', 'private-usuario.2']);
});

test('eliminar la cuenta que las subió borra sus fotos, sus archivos y su comentario en la bitácora; las de otra cuenta quedan', function () {
    avanceSubir($this->operador, $this->solicitud, ['comentario' => 'Pasé por la casa de Ana'])->assertCreated();
    avanceSubir($this->titular, $this->solicitud)->assertCreated();
    $propia = (string) DB::table('sol_solicitud_avances')->where('autor_usuario_id', $this->operador->id)->value('archivo');

    expect(DB::table('plt_bitacoras')->where('tabla', 'sol_solicitud_avances')->where('despues', 'like', '%casa de Ana%')->count())->toBe(1);

    app(EliminacionDeAvances::class)->anonimizar($this->operador->id);

    Storage::disk('local')->assertMissing($propia);
    expect(DB::table('sol_solicitud_avances')->pluck('autor_usuario_id')->all())->toBe([$this->titular->id])
        ->and(Storage::disk('local')->exists((string) DB::table('sol_solicitud_avances')->value('archivo')))->toBeTrue()
        ->and(DB::table('plt_bitacoras')->where('tabla', 'sol_solicitud_avances')->where('despues', 'like', '%casa de Ana%')->count())->toBe(0);
});
