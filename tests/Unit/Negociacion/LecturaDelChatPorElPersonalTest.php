<?php

use App\Dominios\Negociacion\Contratos\LecturaNegociacionParaPanel;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\SolicitudesController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * El personal lee el chat de un servicio solo con un reclamo abierto o un ticket de soporte sin cerrar sobre ESE servicio, y
 * cada lectura queda en la bitácora (ADR 0047, enmienda del 2026-12-09). Sin motivo el panel responde 403, tenga el permiso
 * que tenga; la ficha sola ya no trae el chat.
 */

uses(TestCase::class);

const LCP_LECTOR = 9;

function lcpPanel(array $permisos): AutorizacionPanelWeb
{
    return new class($permisos) implements AutorizacionPanelWeb
    {
        /** @param  list<string>  $permisos */
        public function __construct(private readonly array $permisos) {}

        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, $this->permisos, true);
        }

        public function cascara(Request $request): array
        {
            return [];
        }

        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function primerDestinoVisible(Request $request): string
        {
            return '/';
        }
    };
}

function lcpMundo(): void
{
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuario_preferencias_table',
        'create_sol_solicitudes_servicio_table',
        'create_neg_ofertas_table', 'agrega_no_disponible_a_neg_ofertas',
        'create_neg_mensajes_table',
        'create_rcl_reclamos_table',
        'create_sop_tickets_table',
    ]);

    foreach (['plt_bitacoras', 'sop_tickets', 'rcl_reclamos', 'neg_mensajes', 'sol_solicitudes_servicio'] as $tabla) {
        DB::table($tabla)->delete();
    }

    DB::table('sol_solicitudes_servicio')->insert([
        'id' => 1, 'uuid_cliente' => '00000000-0000-4000-8000-000000000001', 'cliente_id' => 1, 'terreno_id' => 1, 'tipo_aplicacion' => 'fumigacion',
        'hectareas_solicitadas' => '10.0000', 'producto_indicado' => 'Glifosato', 'estado' => 'finalizada', 'created_at' => now(), 'updated_at' => now(),
    ]);

    foreach ([1, 2] as $n) {
        DB::table('neg_mensajes')->insert([
            'id' => $n, 'uuid_cliente' => "30000000-0000-4000-8000-00000000000{$n}", 'solicitud_id' => 1, 'autor_usuario_id' => 40 + $n, 'autor_rol' => $n === 1 ? 'cliente' : 'proveedor',
            'tipo' => 'texto', 'texto' => "Mensaje {$n}", 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

function lcpReclamo(string $estado): int
{
    return DB::table('rcl_reclamos')->insertGetId([
        'solicitud_id' => 1, 'cliente_id' => 1, 'cliente_usuario_id' => 41, 'abierta_por_rol' => 'cliente', 'abierta_por_usuario_id' => 41,
        'motivo' => 'mala_aplicacion', 'detalle' => 'x', 'monto_en_reclamo' => '1.00', 'estado' => $estado, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function lcpTicket(string $estado, ?int $solicitudId = 1): int
{
    return DB::table('sop_tickets')->insertGetId([
        'usuario_id' => 41, 'tipo_cuenta' => 'cliente', 'app' => 'cliente', 'categoria' => 'servicio', 'asunto' => 'Ayuda', 'detalle' => 'Necesito ayuda con el servicio',
        'solicitud_id' => $solicitudId, 'estado' => $estado, 'ultima_actividad_en' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function lcpControlador(array $permisos): SolicitudesController
{
    return new SolicitudesController(lcpPanel($permisos));
}

function lcpChat(SolicitudesController $controlador): mixed
{
    return $controlador->chat(
        Request::create('/panel/solicitudes/1/chat'),
        SolicitudServicio::query()->findOrFail(1),
        app(LecturaCuentas::class),
        app(LecturaContextoSolicitudes::class),
        app(LecturaNegociacionParaPanel::class),
        app(LecturaProveedores::class),
        app(LecturaUbicaciones::class),
    );
}

it('sin reclamo ni ticket abierto no hay lectura: el panel responde 403 y la bitácora no registra nada', function () {
    lcpMundo();
    lcpReclamo('resuelta');
    lcpTicket('cerrado');
    lcpTicket('abierto', null);

    expect(app(LecturaNegociacionParaPanel::class)->accesoAlChat(1))->toBeNull()
        ->and(app(LecturaNegociacionParaPanel::class)->leerChat(1, LCP_LECTOR))->toBeNull();

    try {
        lcpChat(lcpControlador(['solicitudes.solicitud.ver', 'solicitudes.solicitud.ver_seguimiento']));
        $this->fail('Debió responder 403.');
    } catch (HttpException $excepcion) {
        expect($excepcion->getStatusCode())->toBe(403);
    }

    expect(DB::table('plt_bitacoras')->count())->toBe(0);
});

it('sin el permiso de seguimiento responde 403 aunque haya un reclamo abierto', function () {
    lcpMundo();
    lcpReclamo('abierta');

    expect(fn () => lcpChat(lcpControlador(['solicitudes.solicitud.ver'])))->toThrow(HttpException::class)
        ->and(DB::table('plt_bitacoras')->count())->toBe(0);
});

it('con un reclamo abierto o en revisión se lee el chat y cada lectura queda en la bitácora, sin contenido', function (string $estado) {
    lcpMundo();
    $reclamo = lcpReclamo($estado);
    $lectura = app(LecturaNegociacionParaPanel::class);

    $chat = $lectura->leerChat(1, LCP_LECTOR);
    $lectura->leerChat(1, LCP_LECTOR);

    expect($chat['motivo'])->toBe('reclamo')->and($chat['id'])->toBe($reclamo)
        ->and(array_column($chat['mensajes'], 'texto'))->toBe(['Mensaje 1', 'Mensaje 2']);

    $filas = DB::table('plt_bitacoras')->get();
    expect($filas)->toHaveCount(2)
        ->and($filas[0]->accion)->toBe('leido')
        ->and((int) $filas[0]->usuario_id)->toBe(LCP_LECTOR)
        ->and($filas[0]->tabla)->toBe('sol_solicitudes_servicio')
        ->and((int) $filas[0]->registro_id)->toBe(1)
        ->and(json_decode($filas[0]->despues, true))->toBe(['lectura' => 'chat', 'motivo' => 'reclamo', 'reclamo_id' => $reclamo, 'mensajes' => 2, 'desde_mensaje_id' => 1, 'hasta_mensaje_id' => 2])
        ->and($filas[0]->despues)->not->toContain('Mensaje 1');
})->with(['abierta', 'en_revision']);

it('con un ticket de soporte sin cerrar sobre el servicio también se lee, y queda registrado con el ticket', function () {
    lcpMundo();
    $ticket = lcpTicket('en_atencion');

    expect(app(LecturaNegociacionParaPanel::class)->accesoAlChat(1))->toBe(['motivo' => 'soporte', 'id' => $ticket]);

    app(LecturaNegociacionParaPanel::class)->leerChat(1, LCP_LECTOR);

    expect(json_decode(DB::table('plt_bitacoras')->sole()->despues, true))->toMatchArray(['motivo' => 'soporte', 'ticket_id' => $ticket]);
});

it('la ficha de la solicitud ya no trae el chat', function () {
    lcpMundo();
    lcpReclamo('abierta');

    expect(app(LecturaNegociacionParaPanel::class)->deLaSolicitud(1))->toBe(['negociaciones' => []])
        ->and(DB::table('plt_bitacoras')->count())->toBe(0);
});
