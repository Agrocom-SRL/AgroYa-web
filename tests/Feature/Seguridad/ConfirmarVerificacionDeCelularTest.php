<?php

use App\Dominios\Seguridad\Aplicacion\CodigosDeVerificacion;
use App\Dominios\Seguridad\Aplicacion\ConfirmarVerificacionDeCelular;
use App\Dominios\Seguridad\Aplicacion\TokensDeVerificacionDeTelefono;
use App\Dominios\Seguridad\Contratos\TokenDeVerificacionInvalido;
use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Soporte\Esquema;

/*
 * Confirmación del código del celular (ADR 0086, A5): token atado a teléfono y app, un solo uso, 5 intentos y un único
 * fallo hacia fuera. La fila se crea directo con el modelo.
 */

beforeEach(function () {
    Esquema::migrar([
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
        'agrega_correo_a_sec_verificaciones_telefono',
        'create_plt_bitacoras_table',
        'create_plt_configuraciones_table',
        'crea_sec_cuentas_revision',
    ]);
    DB::table('sec_verificaciones_telefono')->delete();
    config(['verificacion.modo_desarrollo' => false]);
});

function verificacionDeCelular(array $extra = []): SecVerificacionDeTelefono
{
    $uuid = (string) Str::uuid();
    $app = $extra['app'] ?? 'cliente';

    return SecVerificacionDeTelefono::query()->create(array_merge([
        'uuid' => $uuid,
        'telefono' => '+59170012345',
        'app' => 'cliente',
        'canal' => 'sms',
        'intentos' => 0,
        'codigo_hash' => CodigosDeVerificacion::hashDeCelular($app, '+59170012345', '123456'),
        'vence_en' => now()->addMinutes(10),
    ], $extra));
}

function confirmarCelular(string $id, string $codigo): array
{
    return app(ConfirmarVerificacionDeCelular::class)->ejecutar($id, $codigo);
}

it('entrega un token de 40 caracteres, guardado con hash y atado al teléfono y a la app', function () {
    $v = verificacionDeCelular(['app' => 'proveedor']);

    $r = confirmarCelular($v->uuid, '123456');

    expect($r['token_de_verificacion'])->toHaveLength(40)->and($r['app'])->toBe('proveedor');
    $v->refresh();
    expect($v->token_hash)->toBe(TokensDeVerificacionDeTelefono::hash($r['token_de_verificacion']))
        ->and($v->token_hash)->not->toBe($r['token_de_verificacion'])
        ->and($v->verificada_en)->not->toBeNull()
        ->and($v->token_vence_en->between(now()->addMinutes(29), now()->addMinutes(31)))->toBeTrue();

    // Un token de celular (SMS retirado, ADR 0089) ya no se canjea en ninguna app.
    $tokens = app(TokensDeVerificacionDeTelefono::class);
    expect(fn () => $tokens->canjear($r['token_de_verificacion'], 'proveedor'))->toThrow(TokenDeVerificacionInvalido::class);
    expect(fn () => $tokens->canjear($r['token_de_verificacion'], 'cliente'))->toThrow(TokenDeVerificacionInvalido::class);
});

it('canjea el token de correo una sola vez y solo en la app con la que se verificó (ADR 0089)', function () {
    $v = verificacionDeCelular([
        'app' => 'proveedor',
        'telefono' => null,
        'correo' => 'ana@ejemplo.bo',
        'canal' => 'correo',
        'codigo_hash' => CodigosDeVerificacion::hashDeCelular('proveedor', 'ana@ejemplo.bo', '123456'),
    ]);

    $token = confirmarCelular($v->uuid, '123456')['token_de_verificacion'];

    $tokens = app(TokensDeVerificacionDeTelefono::class);
    expect(fn () => $tokens->canjear($token, 'cliente'))->toThrow(TokenDeVerificacionInvalido::class);
    expect($tokens->canjear($token, 'proveedor')->correo)->toBe('ana@ejemplo.bo');
    expect(fn () => $tokens->canjear($token, 'proveedor'))->toThrow(TokenDeVerificacionInvalido::class);
});

it('rechaza con la misma excepción todo fallo', function (string $caso) {
    $v = verificacionDeCelular();
    $id = $v->uuid;
    $codigo = '123456';

    match ($caso) {
        'incorrecto' => $codigo = '654321',
        'vencido' => $v->update(['vence_en' => now()->subSecond()]),
        'gastado' => confirmarCelular($id, '123456'),
        'inexistente' => $id = (string) Str::uuid(),
        'sexto' => (function () use ($id) {
            for ($i = 0; $i < 5; $i++) {
                try {
                    confirmarCelular($id, '000111');
                } catch (CodigoInvalido) {
                }
            }
        })(),
    };

    try {
        confirmarCelular($id, $codigo);
        $mensaje = null;
    } catch (CodigoInvalido $e) {
        $mensaje = $e->cuerpo();
    }

    expect($mensaje)->toBe((new CodigoInvalido)->cuerpo())->and($mensaje['codigo'])->toBe('codigo_invalido');
})->with(['incorrecto', 'vencido', 'gastado', 'inexistente', 'sexto']);

it('cuenta los intentos y no deja usar el código correcto tras el quinto fallo', function () {
    $v = verificacionDeCelular();

    foreach (range(1, 5) as $_) {
        expect(fn () => confirmarCelular($v->uuid, '000111'))->toThrow(CodigoInvalido::class);
    }

    expect($v->refresh()->intentos)->toBe(5)->and($v->token_hash)->toBeNull();
});

it('acepta 000000 solo en modo desarrollo', function () {
    $v = verificacionDeCelular();
    expect(fn () => confirmarCelular($v->uuid, '000000'))->toThrow(CodigoInvalido::class);

    config(['verificacion.modo_desarrollo' => true]);
    expect(confirmarCelular($v->uuid, '000000')['token_de_verificacion'])->toHaveLength(40);
});

it('fija la fórmula del hash del código con un valor conocido (igual a la de IniciarVerificacionDeCelular)', function () {
    config(['app.key' => 'clave-de-prueba']);

    expect(CodigosDeVerificacion::hashDeCelular('cliente', '+59170012345', ' 123456 '))
        ->toBe(hash_hmac('sha256', 'celular|cliente|+59170012345|123456', 'clave-de-prueba'))
        ->and(CodigosDeVerificacion::hashDeCelular('cliente', '+59170012345', '123456'))
        ->toBe('05718312f55ac7a42c4b985e7b5c05247d63240a7a790dff36e856d979166f7d');
});
