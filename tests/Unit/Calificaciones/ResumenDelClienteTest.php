<?php

use App\Dominios\Calificaciones\Aplicacion\ResumirCalificacionesDelCliente;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * El resumen que ve el cliente de cómo lo califican los proveedores (`GET
 * /api/clientes/mi/calificaciones`): promedio, conteo y reparto por estrellas de las
 * calificaciones que cuentan para su promedio, solo de su ficha y sin nada de lo que
 * cada proveedor escribió (ADR 0031: esa calificación es privada). Contra el ESQUEMA
 * REAL (las migraciones, en SQLite en memoria).
 */

uses(TestCase::class);

const RESUMEN_USUARIO_ANA = 421;
const RESUMEN_USUARIO_BETO = 422;
const RESUMEN_USUARIO_SIN_FICHA = 423;

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_zonas_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'agrega_reputacion_a_sol_clientes',
        'create_cal_calificaciones_table',
        'create_cal_penalizaciones_table',
    ]);

    foreach (['cal_calificaciones', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach ([1 => RESUMEN_USUARIO_ANA, 2 => RESUMEN_USUARIO_BETO] as $id => $usuario) {
        DB::table('sol_clientes')->insert([
            'id' => $id, 'usuario_id' => $usuario, 'tipo' => 'persona', 'razon_social' => "Cliente {$usuario}",
            'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
});

function calificacionAlCliente(int $clienteId, int $estrellas, string $estado = 'visible', string $autorRol = 'proveedor', string $sujeto = 'cliente'): void
{
    // Una calificación por servicio y lado: cada una en su propia solicitud.
    static $solicitud = 0;
    $solicitud++;

    DB::table('cal_calificaciones')->insert([
        'uuid_cliente' => (string) Str::uuid(),
        'solicitud_id' => $solicitud,
        'proveedor_id' => 7,
        'cliente_id' => $clienteId,
        'autor_usuario_id' => 900,
        'autor_rol' => $autorRol,
        'sujeto_tipo' => $sujeto,
        'sujeto_id' => $sujeto === 'cliente' ? $clienteId : 7,
        'estrellas' => $estrellas,
        'etiquetas' => '[]',
        'comentario' => 'Texto privado del proveedor',
        'estado' => $estado,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('reparte por estrellas, de 5 a 1, las calificaciones que cuentan para el promedio del cliente', function () {
    foreach ([5, 5, 4, 2] as $estrellas) {
        calificacionAlCliente(1, $estrellas);
    }
    calificacionAlCliente(1, 3, 'en_moderacion');
    calificacionAlCliente(1, 1, 'oculta');

    $resumen = app(ResumirCalificacionesDelCliente::class)->ejecutar(RESUMEN_USUARIO_ANA);

    expect($resumen['por_estrellas'])->toBe([5 => 2, 4 => 1, 3 => 1, 2 => 1, 1 => 0])
        ->and($resumen['calificaciones_conteo'])->toBe(5)
        ->and($resumen['calificacion_promedio'])->toBe('3.80')
        ->and(array_keys($resumen))->toBe(['calificacion_promedio', 'calificaciones_conteo', 'por_estrellas', 'rescisiones']);
});

test('solo cuenta lo de su propia ficha y lo que los proveedores le dan a él', function () {
    calificacionAlCliente(1, 5);
    calificacionAlCliente(2, 1);
    calificacionAlCliente(1, 2, 'visible', 'cliente', 'proveedor');

    $resumen = app(ResumirCalificacionesDelCliente::class)->ejecutar(RESUMEN_USUARIO_ANA);

    expect($resumen['por_estrellas'])->toBe([5 => 1, 4 => 0, 3 => 0, 2 => 0, 1 => 0])
        ->and($resumen['calificaciones_conteo'])->toBe(1);
});

test('sin calificaciones, el reparto trae las cinco estrellas en cero', function () {
    $resumen = app(ResumirCalificacionesDelCliente::class)->ejecutar(RESUMEN_USUARIO_BETO);

    expect($resumen['por_estrellas'])->toBe([5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0])
        ->and($resumen['calificaciones_conteo'])->toBe(0);
});

test('una cuenta sin ficha de cliente responde como si no existiera', function () {
    try {
        app(ResumirCalificacionesDelCliente::class)->ejecutar(RESUMEN_USUARIO_SIN_FICHA);
        $this->fail('Debió rechazar la cuenta sin ficha.');
    } catch (CalificacionInvalida $excepcion) {
        expect($excepcion->esAjeno)->toBeTrue();
    }
});
