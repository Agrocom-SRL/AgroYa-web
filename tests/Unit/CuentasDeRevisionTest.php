<?php

use App\Dominios\Seguridad\Aplicacion\ConfirmarVerificacionDeCelular;
use App\Dominios\Seguridad\Aplicacion\CuentasDeRevision;
use App\Dominios\Seguridad\Aplicacion\IniciarVerificacionDeCelular;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Cuentas de revisión de las tiendas (ADR 0097): el código fijo vale solo para los correos listados, solo con el
 * interruptor encendido y en cualquier entorno; a esos correos no se envía nada y cada ingreso queda en la bitácora.
 */

uses(TestCase::class);

final class EnviadorDeRevisionDePrueba implements EnviadorDeCodigo
{
    /** @var list<string> */
    public static array $enviados = [];

    public function disponible(CanalDeCodigo $canal): bool
    {
        return true;
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        self::$enviados[] = $destino->valor;
    }
}

beforeEach(function () {
    Esquema::migrar([
        'create_sec_verificaciones_telefono_table',
        'agrega_columnas_de_codigo_a_sec_verificaciones_telefono',
        'agrega_correo_a_sec_verificaciones_telefono',
        'create_plt_bitacoras_table',
        'create_plt_configuraciones_table',
        'crea_sec_cuentas_revision',
    ]);

    foreach (['sec_verificaciones_telefono', 'sec_cuentas_revision', 'plt_configuraciones', 'plt_bitacoras'] as $tabla) {
        DB::table($tabla)->delete();
    }

    Cache::flush();
    EnviadorDeRevisionDePrueba::$enviados = [];
    config(['verificacion.modo_desarrollo' => false]);
    app()->instance(EnviadorDeCodigo::class, new EnviadorDeRevisionDePrueba);
});

/** Inicia y confirma con el código dado; devuelve si entró. */
function entraConCodigo(string $correo, string $app, string $codigo): bool
{
    $iniciada = app(IniciarVerificacionDeCelular::class)->ejecutar($correo, $app);

    try {
        app(ConfirmarVerificacionDeCelular::class)->ejecutar($iniciada->verificacionId, $codigo);

        return true;
    } catch (CodigoInvalido) {
        return false;
    }
}

it('un correo listado con el interruptor encendido entra con su código fijo sin recibir correo', function () {
    $revision = app(CuentasDeRevision::class);
    $cuenta = $revision->agregar('Revisor@Apple.com', 'cliente', 'App Store');
    $revision->cambiarInterruptor(true);

    expect(entraConCodigo('revisor@apple.com', 'cliente', $cuenta->codigo))->toBeTrue()
        ->and(EnviadorDeRevisionDePrueba::$enviados)->toBe([]);
});

it('el código fijo no vale para la otra app del mismo correo', function () {
    $revision = app(CuentasDeRevision::class);
    $cuenta = $revision->agregar('revisor@apple.com', 'cliente', null);
    $revision->cambiarInterruptor(true);

    expect(entraConCodigo('revisor@apple.com', 'proveedor', $cuenta->codigo))->toBeFalse()
        ->and(EnviadorDeRevisionDePrueba::$enviados)->toBe(['revisor@apple.com']);
});

it('con el interruptor apagado el correo listado no acepta su código fijo y recibe un código real', function () {
    $cuenta = app(CuentasDeRevision::class)->agregar('revisor@google.com', 'proveedor', null);

    expect(entraConCodigo('revisor@google.com', 'proveedor', $cuenta->codigo))->toBeFalse()
        ->and(EnviadorDeRevisionDePrueba::$enviados)->toBe(['revisor@google.com']);
});

it('un correo que no está en la lista nunca acepta un código fijo', function () {
    $revision = app(CuentasDeRevision::class);
    $cuenta = $revision->agregar('revisor@apple.com', 'cliente', null);
    $revision->cambiarInterruptor(true);

    expect(entraConCodigo('otra@example.com', 'cliente', $cuenta->codigo))->toBeFalse();
});

it('el código 000000 sigue sin valer fuera de local o testing', function () {
    config(['app.env' => 'production', 'verificacion.modo_desarrollo' => true]);

    expect(entraConCodigo('ana@example.com', 'cliente', '000000'))->toBeFalse();
});

it('cada ingreso con el código fijo queda en la bitácora sin el código', function () {
    $revision = app(CuentasDeRevision::class);
    $cuenta = $revision->agregar('revisor@apple.com', 'cliente', null);
    $revision->cambiarInterruptor(true);

    entraConCodigo('revisor@apple.com', 'cliente', $cuenta->codigo);

    $fila = DB::table('plt_bitacoras')->where('tabla', 'sec_cuentas_revision')->where('accion', 'actualizado')->latest('id')->first();
    expect($fila)->not->toBeNull()
        ->and((int) DB::table('sec_cuentas_revision')->value('ingresos'))->toBe(1)
        ->and(json_encode(DB::table('plt_bitacoras')->get()))->not->toContain($cuenta->codigo)
        ->and(DB::table('sec_cuentas_revision')->value('codigo'))->not->toBe($cuenta->codigo);
});

it('genera códigos de 6 dígitos que no son triviales', function () {
    foreach (range(1, 200) as $_) {
        $codigo = CuentasDeRevision::generarCodigo();
        expect($codigo)->toMatch('/^\d{6}$/')->and(CuentasDeRevision::esTrivial($codigo))->toBeFalse();
    }

    expect(CuentasDeRevision::esTrivial('000000'))->toBeTrue()
        ->and(CuentasDeRevision::esTrivial('123456'))->toBeTrue()
        ->and(CuentasDeRevision::esTrivial('654321'))->toBeTrue();
});

it('la pestaña lista las cuentas con la insignia y el código para copiarlo', function () {
    $cuenta = app(CuentasDeRevision::class)->agregar('revisor@apple.com', 'proveedor', 'App Store');

    view()->share('errors', new ViewErrorBag);

    $html = view('seguridad::pages.configuracion._revision', [
        'cuentasDeRevision' => app(CuentasDeRevision::class)->listar(),
        'revisionActivas' => false,
    ])->render();

    expect($html)->toContain('revisor@apple.com')
        ->toContain(__('configuracion.revision.insignia'))
        ->toContain($cuenta->codigo)
        ->toContain(__('configuracion.revision.app_proveedor'));
});
