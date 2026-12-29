<?php

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Flota\Contratos\LecturaEquipos;
use App\Dominios\Negociacion\Aplicacion\AutorizarCanalEnVivo;
use App\Dominios\Negociacion\Aplicacion\Participantes;
use App\Dominios\Negociacion\Contratos\OfertaVigenteDelProveedor;
use App\Dominios\Negociacion\Infraestructura\OfertaVigenteDelProveedorEloquent;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Solicitudes\Contratos\DatosSolicitudNegociable;
use App\Dominios\Solicitudes\Contratos\PasosDeSolicitud;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\TestCase;

/*
 * Quién puede suscribirse a cada canal privado del socket. Mundo: cliente 900 dueño de las solicitudes
 * 1 (abierta, con ofertas vigentes de los proveedores 7 y 9), 2 (adjudicada al 7) y 3 (adjudicada al 8; el 7 perdió);
 * cliente 901 ajeno. Proveedor 7: titular 701 y operador 711; proveedor 8: titular 702; proveedor 9: titular 703.
 */

uses(TestCase::class);

function canalSolicitud(int $id, string $estado, ?int $proveedorId): DatosSolicitudNegociable
{
    return new DatosSolicitudNegociable($id, $estado, 1, 900, $proveedorId, null, null, 'fumigacion', '10.0000', '100.0000', null, null, null, null, '0', null, null, null, null);
}

/** @param  list<int>  $restringidas */
function canalesEnVivo(array $restringidas = [], ?OfertaVigenteDelProveedor $ofertas = null): AutorizarCanalEnVivo
{
    $solicitudes = new class implements PasosDeSolicitud
    {
        public function datos(int $solicitudId, bool $bloquear = false): ?DatosSolicitudNegociable
        {
            return [
                1 => canalSolicitud(1, 'con_ofertas', null),
                2 => canalSolicitud(2, 'adjudicada', 7),
                3 => canalSolicitud(3, 'adjudicada', 8),
            ][$solicitudId] ?? null;
        }

        public function marcarConOfertas(int $solicitudId): void {}

        public function reabrirSinOfertas(int $solicitudId): void {}

        public function adjudicar(int $solicitudId, int $proveedorId, int $equipoId, int $ofertaId, string $precioHaAcordado, string $origen, ?int $actorUsuarioId): void {}

        public function equipoOcupado(int $equipoId, ?string $ventanaDesde, ?string $ventanaHasta, int $exceptoSolicitudId): bool
        {
            return false;
        }
    };

    $proveedores = new ProveedoresFalsos(
        [
            7 => new DatosProveedor(7, 701, 'independiente', 'Siete', 'aprobado'),
            8 => new DatosProveedor(8, 702, 'tercero', 'Ocho', 'aprobado'),
            9 => new DatosProveedor(9, 703, 'tercero', 'Nueve', 'aprobado'),
        ],
        [71 => new DatosOperador(71, 7, 711, 'Operador Siete', 'aprobado')],
    );

    $equipos = new class implements LecturaEquipos
    {
        public function aptosDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }

        public function equiposDeCuenta(int $usuarioId, bool $soloVigentes = true, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }

        public function tieneEquipoApto(int $proveedorId, ?DateTimeImmutable $hoy = null): bool
        {
            return false;
        }

        public function vigentesDe(int $proveedorId, ?DateTimeImmutable $hoy = null): array
        {
            return [];
        }
    };

    $ofertas ??= new class implements OfertaVigenteDelProveedor
    {
        public function existe(int $solicitudId, int $proveedorId): bool
        {
            return $solicitudId === 1 && in_array($proveedorId, [7, 9], true);
        }
    };

    $restricciones = new class($restringidas) implements RestriccionesDeCuenta
    {
        /** @param  list<int>  $restringidas */
        public function __construct(private readonly array $restringidas) {}

        public function exigirSinRestriccion(int $usuarioId): void {}

        public function restriccionVigente(int $usuarioId): ?array
        {
            return in_array($usuarioId, $this->restringidas, true)
                ? ['restriccion_id' => 1, 'nivel' => 'suspension', 'desde' => null, 'hasta' => null, 'motivo' => 'x']
                : null;
        }

        public function cuentasRestringidas(): array
        {
            return $this->restringidas;
        }

        public function tienePrioridadBaja(int $usuarioId): bool
        {
            return false;
        }

        public function resumenDeLaCuenta(int $usuarioId): array
        {
            return ['puntos_90d' => 0, 'nivel' => 'ninguno', 'restriccion' => null];
        }
    };

    return new AutorizarCanalEnVivo($solicitudes, $proveedores, $ofertas, new Participantes($solicitudes, $proveedores, $equipos), $restricciones);
}

dataset('canal usuario', [
    'la propia cuenta' => [900, 900, true],
    'otra cuenta' => [900, 901, false],
    'proveedor con id ajeno' => [701, 702, false],
]);

it('autoriza usuario.{id} solo a la propia cuenta', function (int $usuario, int $canal, bool $esperado) {
    expect(canalesEnVivo()->usuario($usuario, $canal))->toBe($esperado);
})->with('canal usuario');

dataset('canal solicitud', [
    'cliente dueño (con ofertas)' => [900, 1, true],
    'cliente dueño (adjudicada)' => [900, 2, true],
    'cliente ajeno' => [901, 1, false],
    'proveedor con oferta vigente' => [701, 1, true],
    'operador del equipo con oferta vigente' => [711, 1, true],
    'otro proveedor con oferta vigente' => [703, 1, true],
    'proveedor sin oferta' => [702, 1, false],
    'adjudicado' => [701, 2, true],
    'operador del equipo adjudicado' => [711, 2, true],
    'perdedor sin oferta vigente' => [701, 3, false],
    'adjudicado en otra solicitud' => [702, 3, true],
    'operador de otro equipo' => [712, 2, false],
    'cuenta sin proveedor' => [905, 2, false],
    'solicitud inexistente' => [900, 999, false],
]);

it('autoriza solicitud.{id} al cliente dueño y al proveedor con oferta vigente o adjudicado', function (int $usuario, int $solicitud, bool $esperado) {
    expect(canalesEnVivo()->solicitud($usuario, $solicitud))->toBe($esperado);
})->with('canal solicitud');

dataset('canal conversacion', [
    'cliente dueño' => [900, 2, 7, true],
    'titular adjudicado' => [701, 2, 7, true],
    'operador del proveedor adjudicado' => [711, 2, 7, true],
    'otro proveedor' => [702, 2, 7, false],
    'el perdedor' => [701, 3, 8, false],
    'cliente ajeno' => [901, 2, 7, false],
    'cliente dueño con proveedor equivocado' => [900, 2, 8, false],
    'adjudicado pidiendo otro proveedor' => [701, 2, 8, false],
    'solicitud sin adjudicar' => [900, 1, 7, false],
    'solicitud inexistente' => [900, 999, 7, false],
]);

it('autoriza conversacion.{solicitudId}.{proveedorId} a las dos partes del hilo', function (int $usuario, int $solicitud, int $proveedor, bool $esperado) {
    expect(canalesEnVivo()->conversacion($usuario, $solicitud, $proveedor))->toBe($esperado);
})->with('canal conversacion');

it('a una cuenta con restricción vigente le deja su canal y el de sus trabajos adjudicados, no el del mercado', function () {
    $canales = canalesEnVivo([900, 701]);

    expect($canales->usuario(900, 900))->toBeTrue()
        ->and($canales->solicitud(900, 2))->toBeTrue()
        ->and($canales->solicitud(701, 2))->toBeTrue()
        ->and($canales->conversacion(900, 2, 7))->toBeTrue()
        ->and($canales->conversacion(701, 2, 7))->toBeTrue()
        ->and($canales->solicitud(900, 1))->toBeFalse()
        ->and($canales->solicitud(701, 1))->toBeFalse();
});

it('solo cuenta como oferta vigente la que está en estado vigente', function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sol_solicitudes_servicio_table', 'create_neg_ofertas_table']);
    DB::table('neg_ofertas')->delete();

    $estados = ['vigente' => 1, 'rechazada' => 2, 'retirada' => 3, 'vencida' => 4, 'reemplazada' => 5, 'cerrada' => 6, 'aceptada' => 7];
    foreach ($estados as $estado => $proveedor) {
        DB::table('neg_ofertas')->insert([
            'uuid_cliente' => "uuid-{$proveedor}", 'solicitud_id' => 50, 'proveedor_id' => $proveedor, 'numero' => 1, 'autor' => 'proveedor', 'tipo' => 'acepta_propuesta',
            'precio_ha' => '10.0000', 'monto_estimado' => '100.00', 'estado' => $estado, 'vence_en' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $contrato = new OfertaVigenteDelProveedorEloquent;

    expect($contrato->existe(50, 1))->toBeTrue();
    foreach ([2, 3, 4, 5, 6, 7] as $proveedor) {
        expect($contrato->existe(50, $proveedor))->toBeFalse();
    }
    expect($contrato->existe(51, 1))->toBeFalse();
});
