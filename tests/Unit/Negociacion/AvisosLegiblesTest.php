<?php

use App\Dominios\Negociacion\Aplicacion\Avisador;
use App\Dominios\Negociacion\Contratos\Eventos\AvisoDeNegociacion;
use App\Dominios\Negociacion\Contratos\Eventos\EstadoDeSolicitudCambio;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Notificaciones\Infraestructura\TextoDeAviso;
use App\Dominios\Solicitudes\Contratos\DatosContextoSolicitud;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use App\Dominios\Solicitudes\Contratos\LecturaUbicaciones;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

uses(TestCase::class);

const AVISO_CLIENTE = 10;
const AVISO_PROVEEDOR = 20;

beforeEach(function () {
    app()->setLocale('es');
    app()->instance(LecturaContextoSolicitudes::class, new class implements LecturaContextoSolicitudes
    {
        public function porIds(array $ids): array
        {
            return [80 => new DatosContextoSolicitud(80, 'Las Palmas', 'Maíz', 'fumigacion', '100.0000', 'abierta', 1, 'Rosa Quispe', null, false, AVISO_CLIENTE, 'SC', 'SC-CORD')];
        }

        public function conteoPorEstado(): array
        {
            return [];
        }
    });
    app()->instance(LecturaUbicaciones::class, new class implements LecturaUbicaciones
    {
        public function catalogo(): array
        {
            return [];
        }

        public function nombreDeDepartamento(string $codigo): ?string
        {
            return 'Santa Cruz';
        }

        public function nombreDeProvincia(string $codigo): ?string
        {
            return 'Cordillera';
        }

        public function provinciaEsDelDepartamento(string $departamentoCodigo, string $provinciaCodigo): bool
        {
            return true;
        }
    });
});

/** @return array<int, array<string, string|int>> */
function avisoEmitido(string $tipo, array $parametros, array $usuarios): array
{
    Event::fake([AvisoDeNegociacion::class, EstadoDeSolicitudCambio::class]);
    app(Avisador::class)->avisar($tipo, "{$tipo}:80", $parametros, 80, $usuarios);
    $emitidos = Event::dispatched(AvisoDeNegociacion::class);
    $capturado = $emitidos->isEmpty() ? [] : $emitidos->first()[0]->parametrosPorUsuario;

    return $capturado;
}

function textoPara(string $tipo, array $parametros, int $usuario): string
{
    $porUsuario = avisoEmitido($tipo, $parametros, [AVISO_CLIENTE, AVISO_PROVEEDOR]);

    return TextoDeAviso::de(TipoNotificacion::from($tipo), [...$parametros, ...$porUsuario[$usuario]]);
}

test('el precio sale con formato y por hectárea', function (string $precio, string $esperado) {
    $texto = textoPara('oferta_recibida', ['solicitud' => 80, 'proveedor' => 'Mamani Agroservicios', 'precio' => $precio], AVISO_CLIENTE);

    expect($texto)->toContain("{$esperado} por hectárea")->not->toContain('.0000')->not->toMatch('/#\d/');
})->with([['117.0000', 'Bs 117'], ['117.5000', 'Bs 117,50'], ['1250.0000', 'Bs 1.250']]);

test('el cliente lee su cultivo y su propiedad; el proveedor, cultivo y departamento sin la propiedad', function () {
    $paraCliente = textoPara('oferta_vencida', ['solicitud' => 80], AVISO_CLIENTE);
    $paraProveedor = textoPara('oferta_vencida', ['solicitud' => 80], AVISO_PROVEEDOR);

    expect($paraCliente)->toContain('tu solicitud de Maíz en Las Palmas')
        ->and($paraProveedor)->toContain('la solicitud de Maíz en Santa Cruz (Cordillera)')
        ->and($paraProveedor)->not->toContain('Las Palmas')->not->toContain('Rosa Quispe');

    $nueva = textoPara('nueva_solicitud_abierta', ['solicitud' => 80, 'hectareas' => '100.0000', 'precio' => '117.0000'], AVISO_PROVEEDOR);
    expect($nueva)->toContain('Maíz en Santa Cruz (Cordillera): 100 ha a Bs 117 por hectárea')->not->toContain('Las Palmas');
});

test('tras adjudicar el proveedor sí lee el nombre de la propiedad', function () {
    expect(textoPara('solicitud_adjudicada', ['solicitud' => 80, 'proveedor' => 'Mamani', 'precio' => '117.5000'], AVISO_PROVEEDOR))
        ->toContain('La solicitud de Maíz en Las Palmas quedó adjudicada')->toContain('Bs 117,50 por hectárea');
});

test('ningún texto de aviso de la negociación lleva número interno ni ceros de relleno', function () {
    $tipos = ['nueva_solicitud_abierta', 'oferta_recibida', 'precio_cambiado', 'solicitud_adjudicada', 'solicitud_finalizada', 'oferta_vencida', 'oferta_rechazada', 'oferta_retirada', 'oferta_retirada_por_autor', 'solicitud_cancelada', 'oferta_no_adjudicada', 'operador_no_disponible', 'mensaje_nuevo', 'solicitud_rescindida'];

    foreach ($tipos as $tipo) {
        foreach ([AVISO_CLIENTE, AVISO_PROVEEDOR] as $usuario) {
            $texto = textoPara($tipo, ['solicitud' => 80, 'proveedor' => 'Mamani', 'precio' => '117.0000', 'hectareas' => '100.0000', 'monto' => '11700.00', 'motivo' => 'x'], $usuario);

            expect($texto)->not->toMatch('/#\d/', $tipo)->not->toContain('.0000', $tipo)->not->toContain(':referencia', $tipo);
        }
    }
});

test('los datos estructurales salen del aviso y los avisos viejos conservan su redacción, con el precio legible, y devuelven null', function () {
    $porUsuario = avisoEmitido('oferta_recibida', ['solicitud' => 80, 'proveedor' => 'Mamani', 'precio' => '117.0000'], [AVISO_CLIENTE]);
    $datos = TextoDeAviso::datos([...['solicitud' => 80], ...$porUsuario[AVISO_CLIENTE]]);

    expect($datos)->toBe(['precio_por_hectarea' => '117.0000', 'proveedor' => 'Mamani', 'hectareas' => '100.0000', 'cultivo' => 'Maíz']);

    $viejo = ['solicitud' => 80, 'proveedor' => 'Mamani', 'precio' => '117.0000'];
    expect(TextoDeAviso::datos($viejo))->toBeNull()
        ->and(TextoDeAviso::de(TipoNotificacion::OfertaRecibida, $viejo))->toBe('«Mamani» ofrece Bs 117 por hectárea en la solicitud #80. Acéptala, haz una contraoferta o recházala antes de que venza.');
});

test('el monto final sale como en el chat', function () {
    expect(textoPara('solicitud_finalizada', ['solicitud' => 80, 'monto' => '9187.50'], AVISO_CLIENTE))->toContain('Bs 9.187,50');
});

test('el aviso de trabajo terminado dice quién lo marcó, y uno anterior conserva su texto', function () {
    $parametros = ['solicitud' => 80, 'monto' => '9187.50'];

    expect(textoPara('solicitud_finalizada', [...$parametros, 'finalizada_por' => 'proveedor'], AVISO_CLIENTE))
        ->toBe('El operador marcó como terminado el trabajo de tu solicitud de Maíz en Las Palmas. Monto a pagar al operador: Bs 9.187,50. Puedes calificarlo durante 7 días o abrir un reclamo.')
        ->and(textoPara('solicitud_finalizada', [...$parametros, 'finalizada_por' => 'cliente'], AVISO_PROVEEDOR))
        ->toBe('El cliente marcó como terminado el trabajo de la solicitud de Maíz en Las Palmas. Monto a cobrar: Bs 9.187,50. Puedes calificarlo durante 7 días.')
        ->and(textoPara('solicitud_finalizada', $parametros, AVISO_CLIENTE))->toContain('quedó terminado');
});

test('el texto del push no lleva número interno de la solicitud', function () {
    foreach ((array) trans('push.cuerpo') as $clave => $texto) {
        expect($texto)->not->toContain('#', $clave)->not->toContain(':recurso', $clave);
    }
});

it('escribe las hectáreas guardadas crudas sin ceros sobrantes y no toca las ya formateadas', function () {
    $cruda = fn (string $hectareas) => TextoDeAviso::de(TipoNotificacion::NuevaSolicitudAbierta, ['solicitud' => 80, 'hectareas' => $hectareas, 'precio' => '100.0000']);

    expect($cruda('12.0000'))->toContain('de 12 ha, a Bs 100 por hectárea')->not->toContain('12.0000')
        ->and($cruda('75.5000'))->toContain('de 75,5 ha, a Bs 100')
        ->and($cruda('12,5'))->toContain('de 12,5 ha, a Bs 100')
        ->and($cruda('1.250'))->toContain('de 1.250 ha, a Bs 100');
});

it('escribe con moneda y sin ceros sobrantes los montos guardados crudos al leer el aviso', function () {
    $oferta = TextoDeAviso::de(TipoNotificacion::OfertaRecibida, ['solicitud' => 80, 'proveedor' => 'Agrocom SRL', 'precio' => '100.0000']);
    $reclamo = TextoDeAviso::de(TipoNotificacion::ReclamoResuelto, ['solicitud' => 80, 'resultado' => 'a favor del cliente', 'monto' => '1250.5000']);
    $yaFormateado = TextoDeAviso::de(TipoNotificacion::OfertaRecibida, ['referencia' => 'Las Palmas', 'proveedor' => 'A', 'precio' => 'Bs 117']);

    expect($oferta)->toContain('ofrece Bs 100 por hectárea')->not->toContain('100.0000')
        ->and($reclamo)->toContain('Reembolso: Bs 1.250,50.')
        ->and($yaFormateado)->toContain('ofrece Bs 117 por');
});
