<?php

use App\Dominios\Seguridad\Aplicacion\CodigosDeVerificacion;
use App\Dominios\Seguridad\Aplicacion\ConfirmarVerificacionDeCelular;
use App\Dominios\Seguridad\Aplicacion\IniciarVerificacionDeCelular;
use App\Dominios\Seguridad\Contratos\CanalDeCodigo;
use App\Dominios\Seguridad\Contratos\DestinoDeCodigo;
use App\Dominios\Seguridad\Contratos\EnviadorDeCodigo;
use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Dominio\Excepciones\CanalNoDisponible;
use App\Dominios\Seguridad\Dominio\Excepciones\CodigoInvalido;
use App\Dominios\Seguridad\Dominio\Excepciones\DemasiadosCodigos;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecVerificacionDeTelefono;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Soporte\Esquema;

/*
 * Iniciar la verificación del correo por código (ADR 0086, A4, y ADR 0089). El enviador es un doble que recuerda lo que
 * se le pidió enviar.
 */

final class EnviadorDeCelularDePrueba implements EnviadorDeCodigo
{
    /** @var list<array{valor: string, codigo: string}> */
    public static array $enviados = [];

    public static bool $disponible = true;

    public function disponible(CanalDeCodigo $canal): bool
    {
        return self::$disponible;
    }

    public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
    {
        self::$enviados[] = ['valor' => $destino->valor, 'codigo' => $codigo];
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
    EnviadorDeCelularDePrueba::$enviados = [];
    EnviadorDeCelularDePrueba::$disponible = true;
    config(['verificacion.modo_desarrollo' => false]);
    app()->instance(EnviadorDeCodigo::class, new EnviadorDeCelularDePrueba);
});

it('guarda solo el hash del código y lo envía por correo', function () {
    $r = app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente');

    expect(EnviadorDeCelularDePrueba::$enviados)->toHaveCount(1);
    $enviado = EnviadorDeCelularDePrueba::$enviados[0];
    expect($enviado['valor'])->toBe('ana@example.com')->and($enviado['codigo'])->toMatch('/^\d{6}$/');

    $fila = SecVerificacionDeTelefono::query()->where('uuid', $r->verificacionId)->firstOrFail();
    expect($fila->codigo_hash)->toBe(CodigosDeVerificacion::hashDeCelular('cliente', 'ana@example.com', $enviado['codigo']))
        ->and($fila->app)->toBe('cliente')->and($fila->canal)->toBe('correo')->and($fila->intentos)->toBe(0);

    $volcado = json_encode(DB::table('sec_verificaciones_telefono')->get());
    expect($volcado)->not->toContain('"'.$enviado['codigo'].'"');
});

it('vence a los 10 minutos y permite reenviar al minuto', function () {
    $this->travelTo(now()->startOfSecond());
    $r = app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente');

    expect(now()->diffInSeconds($r->expiraEn))->toEqualWithDelta(600, 1)
        ->and(now()->diffInSeconds($r->reenviarEn))->toEqualWithDelta(60, 1);
});

it('exige 60 segundos entre dos envíos al mismo correo y app, con los segundos que faltan', function () {
    $caso = app(IniciarVerificacionDeCelular::class);
    $caso->ejecutar('ana@example.com', 'cliente');

    $this->travel(10)->seconds();

    try {
        $caso->ejecutar('ana@example.com', 'cliente');
        $this->fail('Debía pedir esperar.');
    } catch (DemasiadosCodigos $e) {
        expect($e->segundos)->toBeBetween(49, 51)->and($e->motivo)->toBe(DemasiadosCodigos::INTERVALO);
    }

    expect(EnviadorDeCelularDePrueba::$enviados)->toHaveCount(1);
});

it('pedir otro código anula el anterior: queda uno solo vigente', function () {
    $caso = app(IniciarVerificacionDeCelular::class);
    $primera = $caso->ejecutar('ana@example.com', 'cliente');
    $this->travel(61)->seconds();
    $segunda = $caso->ejecutar('ana@example.com', 'cliente');

    expect($segunda->verificacionId)->not->toBe($primera->verificacionId);

    $vigentes = SecVerificacionDeTelefono::query()->where('correo', 'ana@example.com')->where('vence_en', '>', now())->get();
    expect($vigentes)->toHaveCount(1)->and($vigentes[0]->uuid)->toBe($segunda->verificacionId);
});

it('la espera y la vigencia son por app: el mismo correo puede pedir en la otra app', function () {
    $caso = app(IniciarVerificacionDeCelular::class);
    $caso->ejecutar('ana@example.com', 'cliente');
    $caso->ejecutar('ana@example.com', 'proveedor');

    expect(EnviadorDeCelularDePrueba::$enviados)->toHaveCount(2)
        ->and(SecVerificacionDeTelefono::query()->where('vence_en', '>', now())->count())->toBe(2);
});

it('responde con la misma forma para un correo con cuenta y para uno sin cuenta', function () {
    // Reloj fijo: sin él, cruzar un cambio de segundo entre las dos llamadas daba 570 contra 571.
    $this->freezeTime();
    $a = app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente');
    $b = app(IniciarVerificacionDeCelular::class)->ejecutar('otra@example.com', 'cliente');

    expect(array_keys(get_object_vars($a)))->toBe(array_keys(get_object_vars($b)))
        ->and(round($a->reenviarEn->diffInSeconds($a->expiraEn)))->toBe(round($b->reenviarEn->diffInSeconds($b->expiraEn)));
});

it('en modo desarrollo no envía nada y el código válido es 000000', function () {
    config(['verificacion.modo_desarrollo' => true]);

    $r = app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'proveedor');

    expect(EnviadorDeCelularDePrueba::$enviados)->toBeEmpty();
    $fila = SecVerificacionDeTelefono::query()->where('uuid', $r->verificacionId)->firstOrFail();
    expect($fila->codigo_hash)->toBe(CodigosDeVerificacion::hashDeCelular('proveedor', 'ana@example.com', '000000'));
});

it('sin canal configurado lanza CanalNoDisponible y no guarda nada', function () {
    EnviadorDeCelularDePrueba::$disponible = false;

    expect(fn () => app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente'))
        ->toThrow(CanalNoDisponible::class);
    expect(SecVerificacionDeTelefono::query()->count())->toBe(0);
});

it('si el envío falla no deja el código guardado ni gasta la espera', function () {
    app()->instance(EnviadorDeCodigo::class, new class implements EnviadorDeCodigo
    {
        public function disponible(CanalDeCodigo $canal): bool
        {
            return true;
        }

        public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
        {
            throw new CanalNoDisponible($destino->canal);
        }
    });

    expect(fn () => app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente'))->toThrow(CanalNoDisponible::class);
    expect(SecVerificacionDeTelefono::query()->count())->toBe(0);
});

it('rechaza correo o app inválidos y no escribe el código en logs', function () {
    Log::spy();

    expect(fn () => app(IniciarVerificacionDeCelular::class)->ejecutar('abc', 'cliente'))->toThrow(InvalidArgumentException::class);
    expect(fn () => app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'otra'))->toThrow(InvalidArgumentException::class);

    app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente');
    Log::shouldNotHaveReceived('info');
    Log::shouldNotHaveReceived('debug');
});

it('camino completo: iniciar y confirmar con el código recibido devuelve el token; con otro código falla', function () {
    $r = app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente');
    $codigo = EnviadorDeCelularDePrueba::$enviados[0]['codigo'];
    $otro = $codigo === '111111' ? '222222' : '111111';

    expect(fn () => app(ConfirmarVerificacionDeCelular::class)->ejecutar($r->verificacionId, $otro))->toThrow(CodigoInvalido::class);

    $res = app(ConfirmarVerificacionDeCelular::class)->ejecutar($r->verificacionId, $codigo);
    expect($res['token_de_verificacion'])->toHaveLength(40)->and($res['app'])->toBe('cliente');
});

it('con el candado del correo y app tomado lanza DemasiadosCodigos y no envía ni guarda nada', function () {
    $candado = Cache::lock('verificacion-celular:cliente|ana@example.com', 30);
    expect($candado->get())->toBeTrue();

    try {
        app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente');
        $this->fail('Debía rechazar.');
    } catch (DemasiadosCodigos $e) {
        expect($e->motivo)->toBe(DemasiadosCodigos::INTERVALO)->and($e->segundos)->toBeGreaterThan(0);
    } finally {
        $candado->release();
    }

    expect(EnviadorDeCelularDePrueba::$enviados)->toBeEmpty()->and(SecVerificacionDeTelefono::query()->count())->toBe(0);
});

it('si el envío falla el código previo sigue vigente y confirmable', function () {
    $previa = app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente');
    $codigoPrevio = EnviadorDeCelularDePrueba::$enviados[0]['codigo'];
    $this->travel(61)->seconds();

    app()->instance(EnviadorDeCodigo::class, new class implements EnviadorDeCodigo
    {
        public function disponible(CanalDeCodigo $canal): bool
        {
            return true;
        }

        public function enviar(DestinoDeCodigo $destino, string $codigo, PropositoDeCodigo $proposito): void
        {
            throw new CanalNoDisponible($destino->canal);
        }
    });

    expect(fn () => app(IniciarVerificacionDeCelular::class)->ejecutar('ana@example.com', 'cliente'))->toThrow(CanalNoDisponible::class);
    expect(SecVerificacionDeTelefono::query()->count())->toBe(1);

    $res = app(ConfirmarVerificacionDeCelular::class)->ejecutar($previa->verificacionId, $codigoPrevio);
    expect($res['token_de_verificacion'])->toHaveLength(40);
});

it('el código anterior no sirve, ni con su verificacion_id viejo ni con el nuevo', function () {
    $caso = app(IniciarVerificacionDeCelular::class);
    $confirmar = app(ConfirmarVerificacionDeCelular::class);
    $primera = $caso->ejecutar('ana@example.com', 'cliente');
    $this->travel(61)->seconds();
    $segunda = $caso->ejecutar('ana@example.com', 'cliente');
    [$viejo, $nuevo] = array_column(EnviadorDeCelularDePrueba::$enviados, 'codigo');

    expect(fn () => $confirmar->ejecutar($primera->verificacionId, $viejo))->toThrow(CodigoInvalido::class);
    expect(fn () => $confirmar->ejecutar($segunda->verificacionId, $viejo))->toThrow(CodigoInvalido::class);
    expect($confirmar->ejecutar($segunda->verificacionId, $nuevo)['token_de_verificacion'])->toHaveLength(40);
});
