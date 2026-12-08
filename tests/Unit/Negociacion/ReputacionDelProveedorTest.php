<?php

use App\Dominios\Calificaciones\Aplicacion\PenalizarRescision;
use App\Dominios\Calificaciones\Aplicacion\RecalcularReputacion;
use App\Dominios\Negociacion\Aplicacion\ParametrosDeNegociacion;
use App\Dominios\Negociacion\Aplicacion\ReputacionDelProveedor;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\TestCase;

/*
 * Tasa de cancelación del proveedor: cuenta las cancelaciones y las rescisiones tras adjudicar
 * (ADR 0052), sin contar dos veces una misma solicitud. Esquema real en SQLite en memoria.
 */

uses(TestCase::class);

function repTasa(): void
{
    Esquema::migrar(['create_neg_cancelaciones_table', 'create_neg_ofertas_table', 'create_cal_penalizaciones_table']);
    foreach (['neg_cancelaciones', 'neg_ofertas', 'cal_penalizaciones'] as $tabla) {
        DB::table($tabla)->delete();
    }

}

function repAceptada(int $solicitud, int $proveedor = 7): void
{
    DB::table('neg_ofertas')->insert([
        'uuid_cliente' => "u-{$solicitud}-{$proveedor}", 'solicitud_id' => $solicitud, 'proveedor_id' => $proveedor, 'numero' => 1,
        'autor' => 'proveedor', 'tipo' => 'oferta', 'precio_ha' => '10.0000', 'monto_estimado' => '100.00', 'estado' => 'aceptada',
        'vence_en' => now()->addDay(), 'respondida_en' => now()->subDays(5), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function repRescision(int $solicitud, string $parte = 'proveedor', int $proveedor = 7, $cuando = null): void
{
    DB::table('cal_penalizaciones')->insert([
        'solicitud_id' => $solicitud, 'parte' => $parte, 'cliente_id' => 1, 'proveedor_id' => $proveedor, 'autor_usuario_id' => 700,
        'tipo' => 'rescision', 'motivo' => 'Motivo de prueba suficiente.', 'created_at' => $cuando ?? now()->subDays(2), 'updated_at' => now(),
    ]);
}

function repCancelacion(int $solicitud, int $proveedor = 7): void
{
    DB::table('neg_cancelaciones')->insert([
        'solicitud_id' => $solicitud, 'proveedor_id' => $proveedor, 'parte' => 'proveedor', 'motivo' => 'Motivo',
        'created_at' => now()->subDays(3), 'updated_at' => now(),
    ]);
}

function repServicio(): ReputacionDelProveedor
{
    return new ReputacionDelProveedor(
        new ProveedoresFalsos([]),
        new ParametrosDeNegociacion,
        new PenalizarRescision(app(RecalcularReputacion::class)),
    );
}

it('cuenta las rescisiones del proveedor en la tasa de cancelación', function () {
    repTasa();
    repAceptada(1);
    repAceptada(2);
    repAceptada(3);
    repAceptada(4);
    repRescision(3);
    repRescision(4);

    expect(repServicio()->tasa(7))->toBe([
        'tasa_cancelacion' => '0.5000', 'adjudicadas' => 4, 'canceladas' => 2, 'alerta_cancelacion' => true,
    ]);
});

it('no cuenta dos veces una solicitud con cancelación y rescisión', function () {
    repTasa();
    repAceptada(1);
    repAceptada(2);
    repCancelacion(2);
    repRescision(2);

    expect(repServicio()->tasa(7))->toMatchArray(['adjudicadas' => 2, 'canceladas' => 1, 'tasa_cancelacion' => '0.5000']);
});

it('suma cancelaciones y rescisiones de solicitudes distintas', function () {
    repTasa();
    foreach ([1, 2, 3, 4, 5] as $s) {
        repAceptada($s);
    }
    repCancelacion(8);
    repRescision(5);

    expect(repServicio()->tasa(7))->toMatchArray(['adjudicadas' => 6, 'canceladas' => 2, 'tasa_cancelacion' => '0.3333']);
});

it('ignora rescisiones del cliente, de otro proveedor y fuera de la ventana', function () {
    repTasa();
    repAceptada(1);
    repRescision(1, 'cliente');
    repRescision(2, 'proveedor', 8);
    repRescision(3, 'proveedor', 7, now()->subDays(120));

    expect(repServicio()->tasa(7))->toMatchArray(['adjudicadas' => 1, 'canceladas' => 0, 'tasa_cancelacion' => '0.0000', 'alerta_cancelacion' => false]);
});
