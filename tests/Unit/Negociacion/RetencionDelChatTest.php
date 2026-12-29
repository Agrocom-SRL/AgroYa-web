<?php

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Dominio\VarianteDeMedio;
use App\Dominios\Negociacion\Aplicacion\EliminacionDeNegociaciones;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * El chat de un servicio y lo que dura (ADR 0047, puntos 6 y 9, y enmienda del 2026-12-09):
 * - al ejecutar la eliminación de una cuenta se borran sus fotos del chat (el archivo del disco o de R2 y sus derivados) y su texto;
 * - 12 meses después del cierre del servicio (más el plazo para abrir un reclamo) la tarea diaria borra los mensajes, las fotos
 *   y el texto de los reclamos; un servicio sin cerrar o con un reclamo abierto no se purga; los avisos de sistema quedan.
 */

uses(TestCase::class);

const RDC_CLIENTE = 21;

const RDC_PROVEEDOR = 22;

function rdcMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_sol_solicitudes_servicio_table',
        'create_sol_solicitud_cambios_estado_table',
        'create_neg_mensajes_table',
        'create_rcl_reclamos_table',
        'create_rcl_mensajes_table',
    ]);

    foreach (['plt_bitacoras', 'rcl_mensajes', 'rcl_reclamos', 'neg_mensajes', 'sol_solicitud_cambios_estado', 'sol_solicitudes_servicio'] as $tabla) {
        DB::table($tabla)->delete();
    }

    config(['medios.disco' => 'r2']);
    Storage::fake('r2');
}

function rdcSolicitud(int $id, string $estado, ?string $finalizadaEn = null): void
{
    DB::table('sol_solicitudes_servicio')->insert([
        'id' => $id, 'uuid_cliente' => sprintf('00000000-0000-4000-8000-%012d', $id), 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'fumigacion',
        'hectareas_solicitadas' => '10.0000', 'producto_indicado' => 'Glifosato', 'estado' => $estado, 'finalizada_en' => $finalizadaEn,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    if ($finalizadaEn !== null) {
        DB::table('sol_solicitud_cambios_estado')->insert(['solicitud_id' => $id, 'estado_anterior' => 'en_ejecucion', 'estado_nuevo' => $estado, 'origen' => 'cliente', 'created_at' => $finalizadaEn, 'updated_at' => $finalizadaEn]);
    }
}

/** Un mensaje de texto, uno de sistema y una foto guardada en R2 (con su miniatura). @return string ruta de la foto */
function rdcChat(int $solicitudId, int $autor = RDC_CLIENTE): string
{
    static $n = 0;
    $ruta = app(AlmacenDeMedios::class)->guardar(UploadedFile::fake()->image('foto.jpg', 40, 40), "servicios/{$solicitudId}/chat", null, null, false);
    Storage::disk('r2')->put(AlmacenDeMedios::rutaDeDerivado($ruta, VarianteDeMedio::Miniatura), 'x');

    $fila = function (string $tipo, array $extra) use (&$n, $solicitudId, $autor): array {
        return [
            'uuid_cliente' => sprintf('10000000-0000-4000-8000-%012d', ++$n), 'solicitud_id' => $solicitudId, 'autor_usuario_id' => $tipo === 'sistema' ? null : $autor,
            'autor_rol' => $tipo === 'sistema' ? 'sistema' : ($autor === RDC_CLIENTE ? 'cliente' : 'proveedor'), 'tipo' => $tipo, 'evento' => null, 'archivo' => null,
            'hash' => null, 'bytes' => null, 'texto' => 'Llego a las 8, mi número es 70012345', 'created_at' => now(), 'updated_at' => now(), ...$extra,
        ];
    };

    DB::table('neg_mensajes')->insert([
        $fila('texto', []),
        $fila('sistema', ['evento' => 'servicio_finalizado', 'texto' => 'Servicio finalizado']),
        $fila('foto', ['archivo' => $ruta, 'texto' => '', 'hash' => str_repeat('a', 64), 'bytes' => 10]),
    ]);

    return $ruta;
}

function rdcReclamo(int $solicitudId, string $estado, ?string $apelableHasta = null): void
{
    $id = DB::table('rcl_reclamos')->insertGetId([
        'solicitud_id' => $solicitudId, 'cliente_id' => 1, 'cliente_usuario_id' => RDC_CLIENTE, 'abierta_por_rol' => 'cliente', 'abierta_por_usuario_id' => RDC_CLIENTE,
        'motivo' => 'mala_aplicacion', 'detalle' => 'El dron no pasó por el lote norte', 'monto_en_reclamo' => '100.00', 'estado' => $estado,
        'apelable_hasta' => $apelableHasta, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('rcl_mensajes')->insert(['reclamo_id' => $id, 'autor_usuario_id' => RDC_PROVEEDOR, 'autor_rol' => 'proveedor', 'tipo' => 'mensaje', 'texto' => 'Sí pasó, tengo el registro', 'created_at' => now(), 'updated_at' => now()]);
}

it('al ejecutar la eliminación borra las fotos del chat de la cuenta en R2 y su texto; lo de la contraparte queda', function () {
    rdcMundo();
    rdcSolicitud(1, 'finalizada', now()->toDateTimeString());
    $propia = rdcChat(1, RDC_CLIENTE);
    $ajena = rdcChat(1, RDC_PROVEEDOR);

    app(EliminacionDeNegociaciones::class)->anonimizar(RDC_CLIENTE);
    app(EliminacionDeNegociaciones::class)->anonimizar(RDC_CLIENTE);

    Storage::disk('r2')->assertMissing($propia);
    Storage::disk('r2')->assertMissing(AlmacenDeMedios::rutaDeDerivado($propia, VarianteDeMedio::Miniatura));
    Storage::disk('r2')->assertExists($ajena);

    $propios = DB::table('neg_mensajes')->where('autor_usuario_id', RDC_CLIENTE)->get();
    expect($propios)->toHaveCount(2)
        ->and($propios->pluck('tipo')->all())->toBe(['texto', 'texto'])
        ->and($propios->pluck('archivo')->filter()->all())->toBe([])
        ->and($propios->pluck('texto')->unique()->all())->toBe(['[mensaje eliminado]'])
        ->and(DB::table('neg_mensajes')->where('autor_usuario_id', RDC_PROVEEDOR)->where('tipo', 'foto')->value('archivo'))->toBe($ajena);
});

it('a los 12 meses del cierre más el plazo de reclamo borra mensajes, fotos y texto de reclamos; antes no; deja un evento sin contenido', function () {
    rdcMundo();
    rdcSolicitud(1, 'calificada', now()->toDateTimeString());
    $foto = rdcChat(1);
    rdcReclamo(1, 'resuelta', now()->addDays(7)->toDateTimeString());

    $this->travel(12)->months();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();
    expect(DB::table('neg_mensajes')->where('tipo', '!=', 'sistema')->count())->toBe(2);
    Storage::disk('r2')->assertExists($foto);

    $this->travel(31)->days();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();

    expect(DB::table('neg_mensajes')->pluck('tipo')->all())->toBe(['sistema'])
        ->and(DB::table('rcl_reclamos')->value('detalle'))->toBe('[texto eliminado por antigüedad]')
        ->and(DB::table('rcl_mensajes')->value('texto'))->toBe('[texto eliminado por antigüedad]')
        ->and(DB::table('rcl_reclamos')->value('estado'))->toBe('resuelta')
        ->and((string) DB::table('rcl_reclamos')->value('monto_en_reclamo'))->toBeIn(['100', '100.00']);
    Storage::disk('r2')->assertMissing($foto);

    $evento = DB::table('plt_bitacoras')->where('tabla', 'sol_solicitudes_servicio')->where('registro_id', 1)->sole();
    expect($evento->accion)->toBe('eliminado')
        ->and(json_decode($evento->despues, true))->toBe(['purga' => 'retencion_servicio', 'motivo' => 'retencion_vencida', 'mensajes' => 2, 'fotos' => 1, 'fotos_de_avance' => 0, 'textos_de_reclamo' => 2]);

    $this->artisan('servicios:purgar-retencion')->assertSuccessful();
    expect(DB::table('plt_bitacoras')->count())->toBe(1);
});

it('un reclamo abierto detiene la purga; uno resuelto la corre al fin de su plazo de apelación', function () {
    rdcMundo();
    rdcSolicitud(1, 'finalizada', now()->toDateTimeString());
    rdcChat(1);
    rdcReclamo(1, 'abierta');

    $this->travel(14)->months();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();
    expect(DB::table('neg_mensajes')->where('tipo', '!=', 'sistema')->count())->toBe(2);

    DB::table('rcl_reclamos')->update(['estado' => 'resuelta', 'apelable_hasta' => now()->addDays(7), 'updated_at' => now()]);
    $this->travel(12)->months();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();
    expect(DB::table('neg_mensajes')->where('tipo', '!=', 'sistema')->count())->toBe(2);

    $this->travel(8)->days();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();
    expect(DB::table('neg_mensajes')->where('tipo', '!=', 'sistema')->count())->toBe(0);
});

it('un servicio sin cerrar no se purga, aunque su chat sea viejo', function (string $estado) {
    rdcMundo();
    rdcSolicitud(1, $estado);
    rdcChat(1);

    $this->travel(3)->years();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();

    expect(DB::table('neg_mensajes')->where('tipo', '!=', 'sistema')->count())->toBe(2);
})->with(['adjudicada', 'en_ejecucion', 'en_reclamo']);

it('un servicio cancelado se purga a los 12 meses de su cancelación más el plazo de reclamo', function () {
    rdcMundo();
    rdcSolicitud(1, 'cancelada');
    DB::table('sol_solicitud_cambios_estado')->insert(['solicitud_id' => 1, 'estado_anterior' => 'adjudicada', 'estado_nuevo' => 'cancelada', 'origen' => 'cliente', 'created_at' => now(), 'updated_at' => now()]);
    rdcChat(1);

    $this->travel(12)->months();
    $this->travel(29)->days();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();
    expect(DB::table('neg_mensajes')->where('tipo', '!=', 'sistema')->count())->toBe(2);

    $this->travel(2)->days();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();
    expect(DB::table('neg_mensajes')->where('tipo', '!=', 'sistema')->count())->toBe(0);
});

it('la retención del servicio borra también las fotos de avance y sus archivos, aunque no haya chat', function () {
    rdcMundo();
    DB::table('sol_solicitud_avances')->delete();
    rdcSolicitud(1, 'calificada', now()->toDateTimeString());
    rdcSolicitud(2, 'en_ejecucion');

    foreach ([1, 2] as $solicitud) {
        Storage::disk('r2')->put("servicios/{$solicitud}/avances/a.jpg", 'x');
        DB::table('sol_solicitud_avances')->insert([
            'uuid_cliente' => sprintf('20000000-0000-4000-8000-%012d', $solicitud), 'solicitud_id' => $solicitud, 'autor_usuario_id' => RDC_PROVEEDOR,
            'archivo' => "servicios/{$solicitud}/avances/a.jpg", 'hash' => str_repeat('a', 64), 'bytes' => 1, 'comentario' => 'Lote norte', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $this->travel(12)->months();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();
    Storage::disk('r2')->assertExists('servicios/1/avances/a.jpg');

    $this->travel(31)->days();
    $this->artisan('servicios:purgar-retencion')->assertSuccessful();

    Storage::disk('r2')->assertMissing('servicios/1/avances/a.jpg');
    Storage::disk('r2')->assertExists('servicios/2/avances/a.jpg');
    expect(DB::table('sol_solicitud_avances')->pluck('solicitud_id')->all())->toBe([2]);
});
