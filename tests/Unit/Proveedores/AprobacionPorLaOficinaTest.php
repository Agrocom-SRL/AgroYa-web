<?php

use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\AprobacionPropia;
use App\Dominios\Compartido\Dominio\Excepciones\DocumentosIncompletos;
use App\Dominios\Proveedores\Aplicacion\ResolverAprobacion;
use App\Dominios\Proveedores\Dominio\TipoSujetoProveedor as TipoSujeto;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Aprobar a un operador al que le faltan documentos, con el motivo de la oficina (ADR 0062, que amplía el
 * ADR 0046 punto 19): el caso de uso y el controlador del panel contra el ESQUEMA REAL (SQLite en memoria).
 */

uses(TestCase::class);

const AO_TITULAR = 801;
const AO_OPERADOR = 802;
const AO_ADMIN = 900;
const AO_OPERADOR_ID = 11;

/** @var list<string> permisos que concede la autorización de la prueba */
function aoPermisos(?array $nuevos = null): array
{
    static $permisos = [];

    if ($nuevos !== null) {
        $permisos = $nuevos;
    }

    return $permisos;
}

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => AO_TITULAR, 'tipo' => 'independiente', 'razon_social' => 'Proveedor', 'documento_fiscal' => '1111', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert(['id' => AO_OPERADOR_ID, 'proveedor_id' => 1, 'usuario_id' => AO_OPERADOR, 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora]);

    Event::fake([EstadoDeAprobacionCambiado::class]);

    app()->instance(AutorizacionPanelWeb::class, new class implements AutorizacionPanelWeb
    {
        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, aoPermisos(), true);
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
            return '/panel';
        }
    });

    aoPermisos(['proveedores.operador.aprobar']);

    $this->withoutMiddleware();
    $this->actingAs((new SecUser)->forceFill(['id' => AO_ADMIN, 'name' => 'Oficina']), 'interno');
});

function aoOperador(): object
{
    return DB::table('prv_operadores')->where('id', AO_OPERADOR_ID)->first();
}

function aoDocumentosCompletos(): void
{
    foreach (['selfie', 'cedula_anverso', 'cedula_reverso'] as $tipo) {
        DB::table('ver_documentos')->insert(['sujeto_tipo' => 'operador', 'sujeto_id' => AO_OPERADOR_ID, 'tipo' => $tipo, 'archivo_ref' => 'x.pdf', 'mime' => 'application/pdf', 'bytes' => 10, 'estado' => 'aprobado', 'subido_por' => AO_TITULAR, 'created_at' => now(), 'updated_at' => now()]);
    }
}

function aoResolver(?string $motivoDeLaOficina, int $actor = AO_ADMIN): void
{
    app(ResolverAprobacion::class)->ejecutar(TipoSujeto::Operador, AO_OPERADOR_ID, AccionAprobacion::Aprobar, $actor, motivoDeLaOficina: $motivoDeLaOficina);
}

test('con documentos faltantes y sin motivo aprueba igual, marca la verificación y el historial dice qué faltaba (ADR 0103)', function () {
    aoResolver(null);

    expect(aoOperador()->estado)->toBe('aprobado')
        ->and((int) aoOperador()->verificada_por_oficina_por)->toBe(AO_ADMIN)
        ->and(aoOperador()->verificada_por_oficina_en)->not->toBeNull()
        ->and(aoOperador()->verificada_por_oficina_motivo)->toBeNull()
        ->and(DB::table('prv_cambios_estado')->where('sujeto_tipo', 'operador')->value('motivo'))->toContain(__('proveedores.documentos.tipo.selfie'));
    // Lo interno no viaja en el evento que avisa a la persona.
    Event::assertDispatched(EstadoDeAprobacionCambiado::class, fn (EstadoDeAprobacionCambiado $evento) => $evento->motivo === null);
});

test('rehabilitar sigue exigiendo los documentos', function () {
    DB::table('prv_operadores')->where('id', AO_OPERADOR_ID)->update(['estado' => 'suspendido']);

    expect(fn () => app(ResolverAprobacion::class)->ejecutar(TipoSujeto::Operador, AO_OPERADOR_ID, AccionAprobacion::Rehabilitar, AO_ADMIN))
        ->toThrow(DocumentosIncompletos::class);
});

test('el aprobado por la oficina sin documentos vuelve a operar al rehabilitarlo, sin perder quién lo verificó', function () {
    aoPermisos(['proveedores.operador.aprobar']);
    aoResolver('Vino a la oficina');
    $resolver = app(ResolverAprobacion::class);
    $resolver->ejecutar(TipoSujeto::Operador, AO_OPERADOR_ID, AccionAprobacion::Suspender, AO_ADMIN, 'Sanción');

    $resolver->ejecutar(TipoSujeto::Operador, AO_OPERADOR_ID, AccionAprobacion::Rehabilitar, 901);

    expect(aoOperador()->estado)->toBe('aprobado')
        ->and((int) aoOperador()->verificada_por_oficina_por)->toBe(AO_ADMIN);
});

test('con documentos faltantes y motivo de la oficina aprueba, marca la verificación y deja historial y evento', function () {
    aoResolver('  Vino a la oficina con su carnet  ');

    $operador = aoOperador();
    expect($operador->estado)->toBe('aprobado')
        ->and((int) $operador->aprobado_por)->toBe(AO_ADMIN)
        ->and($operador->verificada_por_oficina_en)->not->toBeNull()
        ->and((int) $operador->verificada_por_oficina_por)->toBe(AO_ADMIN)
        ->and($operador->verificada_por_oficina_motivo)->toBe('Vino a la oficina con su carnet')
        ->and(DB::table('prv_cambios_estado')->where('sujeto_tipo', 'operador')->where('estado_nuevo', 'aprobado')->count())->toBe(1);
    Event::assertDispatched(EstadoDeAprobacionCambiado::class, fn (EstadoDeAprobacionCambiado $evento) => $evento->sujetoTipo === 'operador' && $evento->accion === AccionAprobacion::Aprobar);
});

test('con todos sus documentos aprobados se aprueba normal y no queda marcado aunque llegue un motivo', function () {
    aoDocumentosCompletos();

    aoResolver('Motivo que no hace falta');

    expect(aoOperador()->estado)->toBe('aprobado')
        ->and(aoOperador()->verificada_por_oficina_en)->toBeNull()
        ->and(aoOperador()->verificada_por_oficina_motivo)->toBeNull();
});

test('quien dio de alta al operador en la oficina lo aprueba sin sus documentos, como al cliente (ADR 0046 punto 20)', function () {
    DB::table('prv_operadores')->where('id', AO_OPERADOR_ID)->update(['created_by' => AO_ADMIN]);

    aoResolver('Lo comprobé yo en la oficina');

    expect(aoOperador()->estado)->toBe('aprobado')
        ->and((int) aoOperador()->verificada_por_oficina_por)->toBe(AO_ADMIN);
});

test('nadie aprueba su propia cuenta, tampoco por la vía de la oficina', function () {
    expect(fn () => aoResolver('Me apruebo yo', AO_OPERADOR))->toThrow(AprobacionPropia::class);

    expect(aoOperador()->estado)->toBe('pendiente')->and(aoOperador()->verificada_por_oficina_en)->toBeNull();
});

test('la ficha de un operador sin documentos ofrece aprobarlo sin ellos', function () {
    $html = view('components.organisms.cuentas.modales-aprobacion', [
        'acciones' => [AccionAprobacion::Aprobar], 'estado' => EstadoAprobacion::Pendiente,
        'nombre' => 'Ana', 'urlResolver' => '/x', 'modalBase' => 'operador', 'aprobarPorOficina' => true,
    ])->render();

    expect($html)->toContain('name="motivo_oficina"')
        ->and($html)->toContain(e(__('proveedores.aprobacion.oficina.titulo', ['nombre' => 'Ana'])));
});

test('el controlador pasa motivo_oficina y aprueba al operador al que le faltan documentos', function () {
    $this->post('/panel/cuentas/operadores/'.AO_OPERADOR_ID.'/resolver', ['accion' => 'aprobar', 'motivo_oficina' => 'Verificado en persona'])
        ->assertRedirect(route('panel.cuentas.operadores.show', AO_OPERADOR_ID))
        ->assertSessionHas('estado');

    expect(aoOperador()->estado)->toBe('aprobado')
        ->and(aoOperador()->verificada_por_oficina_motivo)->toBe('Verificado en persona');
});

test('el controlador sin motivo_oficina también aprueba', function () {
    $this->post('/panel/cuentas/operadores/'.AO_OPERADOR_ID.'/resolver', ['accion' => 'aprobar'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(aoOperador()->estado)->toBe('aprobado');
});
