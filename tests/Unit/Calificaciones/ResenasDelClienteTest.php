<?php

use App\Dominios\Calificaciones\Aplicacion\ListarResenasDelCliente;
use App\Dominios\Calificaciones\Dominio\Excepciones\CalificacionInvalida;
use App\Dominios\Proveedores\Contratos\DatosOperador;
use App\Dominios\Proveedores\Contratos\DatosProveedor;
use App\Dominios\Proveedores\Contratos\LecturaProveedores;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;
use Tests\Soporte\ProveedoresFalsos;
use Tests\TestCase;

/*
 * Las reseñas que ve el cliente (`GET /api/clientes/mi/calificaciones`, ADR 0051):
 * cada calificación que un proveedor le dio, con el nombre visible del autor y
 * nada más de él; sin las ocultas por moderación y solo las de su propia ficha
 * (invariante 5). Contra el ESQUEMA REAL (las migraciones, en SQLite en memoria).
 */

uses(TestCase::class);

const RESENAS_USUARIO_ANA = 431;
const RESENAS_USUARIO_BETO = 432;
const RESENAS_USUARIO_SIN_FICHA = 433;
const RESENAS_TITULAR = 900;
const RESENAS_OPERADOR = 901;

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sol_zonas_table',
        'create_sol_clientes_table',
        'create_sol_terrenos_table',
        'create_sol_solicitudes_servicio_table',
        'agrega_reputacion_a_sol_clientes',
        'create_cal_calificaciones_table',
    ]);

    foreach (['cal_calificaciones', 'sol_clientes'] as $tabla) {
        DB::table($tabla)->delete();
    }

    foreach ([1 => RESENAS_USUARIO_ANA, 2 => RESENAS_USUARIO_BETO] as $id => $usuario) {
        DB::table('sol_clientes')->insert([
            'id' => $id, 'usuario_id' => $usuario, 'tipo' => 'persona', 'razon_social' => "Cliente {$usuario}",
            'estado' => 'aprobado', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    app()->instance(LecturaProveedores::class, new ProveedoresFalsos(
        [7 => new DatosProveedor(7, RESENAS_TITULAR, 'independiente', 'Fumigaciones del Oriente', 'aprobado')],
        [3 => new DatosOperador(3, 7, RESENAS_OPERADOR, 'Rubén Saavedra', 'aprobado')],
    ));
});

/** @param  list<string>  $etiquetas */
function resenaAlCliente(int $clienteId, int $estrellas, string $creada, string $estado = 'visible', int $autor = RESENAS_TITULAR, string $autorRol = 'proveedor', string $sujeto = 'cliente', ?string $comentario = 'Buen acceso al lote', array $etiquetas = ['acceso_lote']): void
{
    static $solicitud = 0;
    $solicitud++;

    DB::table('cal_calificaciones')->insert([
        'uuid_cliente' => (string) Str::uuid(),
        'solicitud_id' => $solicitud,
        'proveedor_id' => 7,
        'cliente_id' => $clienteId,
        'autor_usuario_id' => $autor,
        'autor_rol' => $autorRol,
        'sujeto_tipo' => $sujeto,
        'sujeto_id' => $sujeto === 'cliente' ? $clienteId : 7,
        'estrellas' => $estrellas,
        'etiquetas' => json_encode($etiquetas),
        'comentario' => $comentario,
        'estado' => $estado,
        'created_at' => $creada,
        'updated_at' => $creada,
    ]);
}

test('el cliente ve cada reseña con puntaje, etiquetas, comentario, fecha y autor, las más recientes primero', function () {
    resenaAlCliente(1, 4, '2026-11-20 10:00:00');
    resenaAlCliente(1, 5, '2026-11-25 10:00:00', autor: RESENAS_OPERADOR, comentario: null, etiquetas: []);

    $datos = app(ListarResenasDelCliente::class)->ejecutar(RESENAS_USUARIO_ANA);

    expect($datos['total'])->toBe(2)
        ->and($datos['pagina'])->toBe(1)
        ->and($datos['paginas'])->toBe(1)
        ->and(array_column($datos['resenas'], 'estrellas'))->toBe([5, 4]);

    [$reciente, $antigua] = $datos['resenas'];

    expect($reciente['autor'])->toBe(['nombre' => 'Rubén Saavedra'])
        ->and($reciente['comentario'])->toBeNull()
        ->and($reciente['etiquetas'])->toBe([])
        ->and($antigua['autor'])->toBe(['nombre' => 'Fumigaciones del Oriente'])
        ->and($antigua['comentario'])->toBe('Buen acceso al lote')
        ->and($antigua['etiquetas'])->toBe(['acceso_lote'])
        ->and($antigua['creada_en'])->toStartWith('2026-11-20T10:00:00');
});

test('las ocultas por moderación no se muestran; las reportadas siguen mientras se decide', function () {
    resenaAlCliente(1, 1, '2026-11-20 10:00:00', 'oculta', comentario: 'Insulto');
    resenaAlCliente(1, 3, '2026-11-21 10:00:00', 'en_moderacion');
    resenaAlCliente(1, 5, '2026-11-22 10:00:00');

    $datos = app(ListarResenasDelCliente::class)->ejecutar(RESENAS_USUARIO_ANA);

    expect(array_column($datos['resenas'], 'estrellas'))->toBe([5, 3])
        ->and(array_column($datos['resenas'], 'comentario'))->not->toContain('Insulto')
        ->and($datos['total'])->toBe(2);
});

test('del autor sale solo el nombre: ni teléfono, ni correo, ni documento, ni ids de cuenta', function () {
    resenaAlCliente(1, 5, '2026-11-22 10:00:00', autor: RESENAS_OPERADOR);

    $resena = app(ListarResenasDelCliente::class)->ejecutar(RESENAS_USUARIO_ANA)['resenas'][0];

    expect(array_keys($resena))->toBe(['id', 'solicitud_id', 'autor', 'estrellas', 'etiquetas', 'comentario', 'creada_en'])
        ->and(array_keys($resena['autor']))->toBe(['nombre'])
        ->and(json_encode($resena))->not->toContain((string) RESENAS_OPERADOR);
});

test('solo las del cliente del token y solo las que le dan los proveedores a él', function () {
    resenaAlCliente(1, 5, '2026-11-22 10:00:00');
    resenaAlCliente(2, 1, '2026-11-23 10:00:00', comentario: 'De otro cliente');
    resenaAlCliente(1, 2, '2026-11-24 10:00:00', autorRol: 'cliente', sujeto: 'proveedor', comentario: 'La que escribió el cliente');

    $ana = app(ListarResenasDelCliente::class)->ejecutar(RESENAS_USUARIO_ANA);
    $beto = app(ListarResenasDelCliente::class)->ejecutar(RESENAS_USUARIO_BETO);

    expect(array_column($ana['resenas'], 'estrellas'))->toBe([5])
        ->and(array_column($beto['resenas'], 'comentario'))->toBe(['De otro cliente']);
});

test('pagina de a 20', function () {
    for ($i = 1; $i <= 21; $i++) {
        resenaAlCliente(1, 5, sprintf('2026-11-01 10:%02d:00', $i));
    }

    $primera = app(ListarResenasDelCliente::class)->ejecutar(RESENAS_USUARIO_ANA);
    $segunda = app(ListarResenasDelCliente::class)->ejecutar(RESENAS_USUARIO_ANA, 2);

    expect(count($primera['resenas']))->toBe(20)
        ->and($primera['paginas'])->toBe(2)
        ->and($primera['total'])->toBe(21)
        ->and(count($segunda['resenas']))->toBe(1);
});

test('una cuenta sin ficha de cliente responde como si no existiera', function () {
    try {
        app(ListarResenasDelCliente::class)->ejecutar(RESENAS_USUARIO_SIN_FICHA);
        $this->fail('Debió rechazar la cuenta sin ficha.');
    } catch (CalificacionInvalida $excepcion) {
        expect($excepcion->esAjeno)->toBeTrue();
    }
});
