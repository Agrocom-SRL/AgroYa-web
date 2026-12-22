<?php

use App\Dominios\Proveedores\Contratos\SujetosEquivalentesDeProveedor;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Api\DocumentosController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * ADR 0101, punto 1: los documentos de identidad se guardan siempre con sujeto `operador`. La ruta vieja
 * (`/api/proveedores/documentos*`) sigue aceptando `sujeto_tipo=proveedor` de la app instalada de un
 * independiente, pero lo traduce a su operador equivalente antes de guardar y de leer; la migración
 * `2027_02_05_100200_migra_documentos_de_proveedor_independiente_a_operador` mueve lo que ya quedó bajo
 * `proveedor` con ese mismo criterio, con su respaldo para el `down()`.
 */

uses(TestCase::class);

const DCO_TITULAR = 801;
const DCO_PROVEEDOR_INDEPENDIENTE = 31;
const DCO_OPERADOR_INDEPENDIENTE = 32;
const DCO_PROVEEDOR_TERCERO = 33;
const DCO_OPERADOR_TERCERO = 34;
const DCO_ADMIN = 900;

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'agrega_verificacion_por_oficina_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_operadores',
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();

    DB::table('prv_proveedores')->insert([
        'id' => DCO_PROVEEDOR_INDEPENDIENTE, 'usuario_titular_id' => DCO_TITULAR, 'tipo' => 'independiente', 'razon_social' => 'Juana Mamani',
        'documento_fiscal' => '1234567', 'telefono' => '+59170099887', 'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => DCO_OPERADOR_INDEPENDIENTE, 'proveedor_id' => DCO_PROVEEDOR_INDEPENDIENTE, 'usuario_id' => DCO_TITULAR, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    // Un `tercero` no es su propio operador: no hay equivalente a quien traducir (ADR 0101, «qué queda para después»).
    DB::table('prv_proveedores')->insert([
        'id' => DCO_PROVEEDOR_TERCERO, 'usuario_titular_id' => 850, 'tipo' => 'tercero', 'razon_social' => 'Fumigaciones Oriente SRL',
        'documento_fiscal' => '7654321', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    DB::table('prv_operadores')->insert([
        'id' => DCO_OPERADOR_TERCERO, 'proveedor_id' => DCO_PROVEEDOR_TERCERO, 'usuario_id' => 851, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
});

function dcoDocumento(string $sujetoTipo, int $sujetoId, string $tipo, string $estado, ?string $revisadoEn = null): int
{
    $ahora = now();

    return DB::table('ver_documentos')->insertGetId([
        'sujeto_tipo' => $sujetoTipo, 'sujeto_id' => $sujetoId, 'tipo' => $tipo, 'estado' => $estado,
        'archivo_ref' => 'x/documentos/a.jpg', 'mime' => 'image/jpeg', 'bytes' => 1000,
        'subido_por' => DCO_TITULAR, 'revisado_por' => $estado === 'aprobado' ? DCO_ADMIN : null,
        'revisado_en' => $revisadoEn, 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
}

function dcoMigracionDeSujeto(): object
{
    $archivos = glob(database_path('migrations/*_migra_documentos_de_proveedor_independiente_a_operador.php')) ?: [];
    expect($archivos)->toHaveCount(1);

    return require $archivos[0];
}

test('traduce proveedor al operador equivalente del independiente; un tercero sin equivalencia no cambia', function () {
    $controlador = app(DocumentosController::class);
    $metodo = new ReflectionMethod($controlador, 'sujetoDeEscritura');

    [$tipo, $id] = $metodo->invoke($controlador, TipoSujeto::Proveedor, DCO_PROVEEDOR_INDEPENDIENTE);
    expect($tipo)->toBe(TipoSujeto::Operador)->and($id)->toBe(DCO_OPERADOR_INDEPENDIENTE);

    // Decisión del dueño (2026-12-22): ya no hay fallback a `proveedor`. Un `tercero` sin operador equivalente
    // es un sujeto ajeno (404), nunca se guarda ni se lee con sujeto `proveedor`.
    expect(fn () => $metodo->invoke($controlador, TipoSujeto::Proveedor, DCO_PROVEEDOR_TERCERO))
        ->toThrow(NotFoundHttpException::class);

    // `operador` nunca se traduce: ya es el sujeto final.
    [$tipo, $id] = $metodo->invoke($controlador, TipoSujeto::Operador, DCO_OPERADOR_INDEPENDIENTE);
    expect($tipo)->toBe(TipoSujeto::Operador)->and($id)->toBe(DCO_OPERADOR_INDEPENDIENTE);
});

test('SujetosEquivalentes sigue haciendo contar el documento bajo `proveedor` como del operador (sin esta migración todavía corrida)', function () {
    dcoDocumento('proveedor', DCO_PROVEEDOR_INDEPENDIENTE, 'selfie', 'aprobado', (string) now());

    $pares = app(SujetosEquivalentesDeProveedor::class)->de('operador', DCO_OPERADOR_INDEPENDIENTE);

    expect(collect($pares)->pluck('tipo')->sort()->values()->all())->toEqual(['operador', 'proveedor']);
});

test('la migración mueve los documentos de un independiente de proveedor a operador y el down() los deja como estaban', function () {
    $selfieId = dcoDocumento('proveedor', DCO_PROVEEDOR_INDEPENDIENTE, 'selfie', 'aprobado', (string) now());
    $cedulaId = dcoDocumento('proveedor', DCO_PROVEEDOR_INDEPENDIENTE, 'cedula_anverso', 'en_revision');
    // Del `tercero`: no hay operador equivalente, así que no se toca.
    $terceroId = dcoDocumento('proveedor', DCO_PROVEEDOR_TERCERO, 'selfie', 'aprobado', (string) now());

    $migracion = dcoMigracionDeSujeto();
    $migracion->up();

    $selfie = DB::table('ver_documentos')->find($selfieId);
    $cedula = DB::table('ver_documentos')->find($cedulaId);
    $tercero = DB::table('ver_documentos')->find($terceroId);

    expect($selfie->sujeto_tipo)->toBe('operador')->and($selfie->sujeto_id)->toBe(DCO_OPERADOR_INDEPENDIENTE)->and($selfie->estado)->toBe('aprobado')
        ->and($cedula->sujeto_tipo)->toBe('operador')->and($cedula->sujeto_id)->toBe(DCO_OPERADOR_INDEPENDIENTE)->and($cedula->estado)->toBe('en_revision')
        ->and($tercero->sujeto_tipo)->toBe('proveedor')->and($tercero->sujeto_id)->toBe(DCO_PROVEEDOR_TERCERO);

    $respaldo = DB::table('respaldo_ver_documentos_sujeto')->where('documento_id', $selfieId)->first();
    expect($respaldo->sujeto_tipo_anterior)->toBe('proveedor')->and($respaldo->sujeto_id_anterior)->toBe(DCO_PROVEEDOR_INDEPENDIENTE)
        ->and($respaldo->estado_anterior)->toBe('aprobado');
    expect(DB::table('respaldo_ver_documentos_sujeto')->where('documento_id', $terceroId)->exists())->toBeFalse();

    $migracion->down();

    $selfie = DB::table('ver_documentos')->find($selfieId);
    $cedula = DB::table('ver_documentos')->find($cedulaId);

    expect($selfie->sujeto_tipo)->toBe('proveedor')->and($selfie->sujeto_id)->toBe(DCO_PROVEEDOR_INDEPENDIENTE)->and($selfie->estado)->toBe('aprobado')
        ->and($cedula->sujeto_tipo)->toBe('proveedor')->and($cedula->sujeto_id)->toBe(DCO_PROVEEDOR_INDEPENDIENTE)->and($cedula->estado)->toBe('en_revision')
        ->and(Schema::hasTable('respaldo_ver_documentos_sujeto'))->toBeFalse();
});

test('si el operador ya tenía su propio documento aprobado o en revisión, gana el más nuevo y el otro pasa a historia', function () {
    // Ya existía, subido por el panel bajo `operador` directamente.
    $viejoAprobado = dcoDocumento('operador', DCO_OPERADOR_INDEPENDIENTE, 'cedula_anverso', 'aprobado', '2026-01-01 00:00:00');
    $viejoEnRevision = dcoDocumento('operador', DCO_OPERADOR_INDEPENDIENTE, 'selfie', 'en_revision');

    // Lo que trae la app vieja bajo `proveedor`, más nuevo.
    $nuevoAprobado = dcoDocumento('proveedor', DCO_PROVEEDOR_INDEPENDIENTE, 'cedula_anverso', 'aprobado', '2026-06-01 00:00:00');
    $nuevoEnRevision = dcoDocumento('proveedor', DCO_PROVEEDOR_INDEPENDIENTE, 'selfie', 'en_revision');

    dcoMigracionDeSujeto()->up();

    expect(DB::table('ver_documentos')->find($nuevoAprobado)->estado)->toBe('aprobado')
        ->and(DB::table('ver_documentos')->find($viejoAprobado)->estado)->toBe('archivado')
        ->and(DB::table('ver_documentos')->find($viejoAprobado)->archivado_en)->not->toBeNull()
        ->and(DB::table('ver_documentos')->find($nuevoEnRevision)->estado)->toBe('en_revision')
        ->and(DB::table('ver_documentos')->find($viejoEnRevision)->estado)->toBe('anulado')
        ->and(DB::table('ver_documentos')->find($viejoEnRevision)->anulado_en)->not->toBeNull();

    // Ninguno de los dos quedó con sujeto `proveedor`, y cada uno tiene su propio respaldo para el down().
    expect(DB::table('ver_documentos')->where('sujeto_tipo', 'proveedor')->where('sujeto_id', DCO_PROVEEDOR_INDEPENDIENTE)->count())->toBe(0)
        ->and(DB::table('respaldo_ver_documentos_sujeto')->whereIn('documento_id', [$viejoAprobado, $viejoEnRevision, $nuevoAprobado, $nuevoEnRevision])->count())->toBe(4);
});
