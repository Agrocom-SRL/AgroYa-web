<?php

use App\Dominios\Notificaciones\Aplicacion\ArmarPush;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\Http\Controllers\Api\NotificacionesController;
use App\Dominios\Seguridad\Contratos\CanalesDeAvisoDeCuenta;
use App\Dominios\Solicitudes\Contratos\DatosContextoSolicitud;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * `estado_solicitud` y `rescindida` en la lista de avisos y en el `data` del push (ADR 0059): salen del contrato de
 * Solicitudes, con una sola lectura por página, y solo para avisos cuyo recurso es una solicitud.
 */

uses(TestCase::class);

beforeEach(fn () => app()->setLocale('es'));

/** Contrato falso que cuenta las lecturas. */
function lecturaFalsa(): object
{
    return new class implements LecturaContextoSolicitudes
    {
        public int $llamadas = 0;

        /** @var list<list<int>> */
        public array $pedidos = [];

        public function porIds(array $ids): array
        {
            $this->llamadas++;
            $this->pedidos[] = $ids;
            $datos = [
                7 => ['adjudicada', false],
                8 => ['finalizada', true],
            ];
            $salida = [];

            foreach ($ids as $id) {
                if (isset($datos[$id])) {
                    $salida[$id] = new DatosContextoSolicitud($id, 'Lote', null, 'fumigacion', '10.00', $datos[$id][0], 1, 'Cliente', null, $datos[$id][1]);
                }
            }

            return $salida;
        }

        public function conteoPorEstado(): array
        {
            return [];
        }
    };
}

test('el push de una solicitud lleva estado_solicitud y rescindida como texto, y los demás recursos no', function () {
    $canales = new class implements CanalesDeAvisoDeCuenta
    {
        public function canales(int $usuarioId): array
        {
            return ['sonido' => true, 'vibracion' => true];
        }
    };
    $armar = new ArmarPush(lecturaFalsa(), $canales);
    $armada = fn (TipoNotificacion $t, RecursoNotificable $r, int $id) => new NotificacionArmada($t, "{$t->value}:{$id}", [], $r, $id, [1]);

    $adjudicada = $armar->para($armada(TipoNotificacion::SolicitudAdjudicada, RecursoNotificable::Solicitud, 7), 1, 1);
    $rescindida = $armar->para($armada(TipoNotificacion::SolicitudRescindida, RecursoNotificable::Solicitud, 8), 2, 1);
    $cuenta = $armar->para($armada(TipoNotificacion::SujetoAprobado, RecursoNotificable::Proveedor, 7), 3, 1);

    expect($adjudicada->datos)->toMatchArray(['estado_solicitud' => 'adjudicada', 'rescindida' => 'false', 'canal' => 'ofertas'])
        ->and($rescindida->datos)->toMatchArray(['estado_solicitud' => 'finalizada', 'rescindida' => 'true'])
        ->and($cuenta->datos)->not->toHaveKey('estado_solicitud')->not->toHaveKey('rescindida');
});

test('la lista de avisos trae el estado y la rescisión con una sola lectura del contrato para toda la página', function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_ntf_notificaciones_table']);
    $ahora = now();

    foreach ([[7, 'solicitud', 'oferta_recibida'], [8, 'solicitud', 'solicitud_rescindida'], [7, 'solicitud', 'precio_cambiado'], [99, 'solicitud', 'oferta_vencida'], [12, 'proveedor', 'sujeto_aprobado']] as $i => [$id, $recurso, $tipo]) {
        DB::table('ntf_notificaciones')->insert([
            'usuario_id' => 5, 'tipo' => $tipo, 'clave_evento' => "k{$i}", 'recurso_tipo' => $recurso, 'recurso_id' => $id,
            'created_at' => $ahora->copy()->subMinutes(10 - $i), 'updated_at' => $ahora,
        ]);
    }

    Auth::guard('sanctum')->setUser(new GenericUser(['id' => 5]));
    $lectura = lecturaFalsa();
    $data = app(NotificacionesController::class)->index(Request::create('/api/notificaciones', 'GET'), $lectura)->getData(true)['data'];
    $porTipo = array_column($data, null, 'tipo');

    expect($lectura->llamadas)->toBe(1)
        ->and($lectura->pedidos[0])->toEqualCanonicalizing([7, 8, 99])
        ->and($porTipo['oferta_recibida'])->toMatchArray(['estado_solicitud' => 'adjudicada', 'rescindida' => false])
        ->and($porTipo['solicitud_rescindida'])->toMatchArray(['estado_solicitud' => 'finalizada', 'rescindida' => true])
        ->and($porTipo['oferta_vencida'])->toMatchArray(['estado_solicitud' => null, 'rescindida' => null])
        ->and($porTipo['sujeto_aprobado'])->toMatchArray(['estado_solicitud' => null, 'rescindida' => null]);
});
