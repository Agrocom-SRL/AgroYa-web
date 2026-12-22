<?php

use App\Dominios\Seguridad\Contratos\IdentidadOperarioToken;
use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Api\DocumentosController;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\CargarDocumentoDeSujetoRequest;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * `POST /api/proveedores/documentos` (ADR 0101, punto 1, cerrado el 2026-12-22): la app instalada de un
 * proveedor independiente sigue mandando `sujeto_tipo=proveedor` con su propio `proveedor_id`, pero el
 * servidor nunca vuelve a guardar un documento con ese sujeto: lo traduce siempre a su operador titular
 * ({@see \App\Dominios\Proveedores\Contratos\AlcanceDeSujetoProveedor::operadorTitularDe()}) antes de guardar.
 */

uses(TestCase::class);

const DPO_TITULAR = 601;

beforeEach(function () {
    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_usuario_preferencias_table',
        'create_prv_proveedores_table',
        'create_prv_operadores_table',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
    ]);

    foreach (['ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    Storage::fake('local');
});

/** @return array{0: int, 1: int} [proveedorId, operadorId] de un independiente, titular de los dos. */
function dpoIndependiente(): array
{
    $ahora = now();
    DB::table('sec_usuarios')->insert(['id' => DPO_TITULAR, 'name' => 'Tit', 'username' => 'tit-dpo', 'password' => 'x', 'type' => 'interno', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);

    $proveedorId = DB::table('prv_proveedores')->insertGetId([
        'usuario_titular_id' => DPO_TITULAR, 'tipo' => 'independiente', 'razon_social' => 'Juana Mamani',
        'documento_fiscal' => '1234567', 'telefono' => '+59170099887', 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);
    $operadorId = DB::table('prv_operadores')->insertGetId([
        'proveedor_id' => $proveedorId, 'usuario_id' => DPO_TITULAR, 'estado' => 'pendiente',
        'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    return [$proveedorId, $operadorId];
}

it('un documento que llega con sujeto_tipo=proveedor se guarda con sujeto operador', function () {
    [$proveedorId, $operadorId] = dpoIndependiente();

    Auth::guard('sanctum')->setUser(new GenericUser(['id' => DPO_TITULAR]));
    app()->instance(IdentidadOperarioToken::class, new class implements IdentidadOperarioToken
    {
        public function personaId(Request $request): ?int
        {
            return null;
        }

        public function tienePermiso(Request $request, string $codigo): bool
        {
            return true;
        }
    });

    $peticion = CargarDocumentoDeSujetoRequest::create('/api/proveedores/documentos', 'POST', [
        'sujeto_tipo' => 'proveedor',
        'sujeto_id' => $proveedorId,
        'tipo' => 'selfie',
    ], [], ['archivo' => UploadedFile::fake()->image('selfie.jpg', 600, 600)]);
    $peticion->setContainer(app())->setRedirector(app('redirect'))->validateResolved();

    $respuesta = app(DocumentosController::class)->store($peticion);

    expect($respuesta->getStatusCode())->toBe(201);

    $documento = DB::table('ver_documentos')->first();
    expect($documento->sujeto_tipo)->toBe('operador')
        ->and((int) $documento->sujeto_id)->toBe($operadorId)
        ->and(DB::table('ver_documentos')->where('sujeto_tipo', 'proveedor')->count())->toBe(0);
});
