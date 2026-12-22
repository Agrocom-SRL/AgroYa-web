<?php

use App\Dominios\Compartido\Aplicacion\Medios\AlmacenDeMedios;
use App\Dominios\Compartido\Aplicacion\Medios\RegistrarAccesoAMedio;
use App\Dominios\Seguridad\Contratos\AutorizacionPanelWeb;
use App\Dominios\Seguridad\Dominio\PermisosReservados;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Verificacion\Aplicacion\CargarDocumento;
use App\Dominios\Verificacion\Aplicacion\ItemsDeRevisionDeDocumentos;
use App\Dominios\Verificacion\Aplicacion\ResolverSujeto;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use App\Dominios\Verificacion\Infraestructura\Http\Controllers\Web\DocumentosController;
use App\Dominios\Verificacion\Infraestructura\Http\Requests\SubirDocumentoDePanelRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Subida de documentos desde la oficina: permiso propio, origen «oficina», versiones (un aprobado no se
 * reemplaza: el nuevo queda pendiente) y el ítem del modal con la versión vigente al lado.
 */

uses(TestCase::class);

function oficinaPanel(array $permisos): AutorizacionPanelWeb
{
    return new class($permisos) implements AutorizacionPanelWeb
    {
        /** @param  list<string>  $permisos */
        public function __construct(private readonly array $permisos) {}

        public function tienePermiso(Request $request, string $codigoPermiso): bool
        {
            return in_array($codigoPermiso, $this->permisos, true);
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
            return '/';
        }
    };
}

function oficinaMundo(): void
{
    // `create_prv_operadores_table`: un proveedor independiente es también su propio operador
    // ({@see \App\Dominios\Proveedores\Aplicacion\SujetosEquivalentes}), así que la tabla tiene que existir
    // aunque esta prueba no cargue ningún operador.
    Esquema::migrar(['create_plt_bitacoras_table', 'create_sec_usuarios_table', 'create_sec_usuario_preferencias_table', 'create_prv_proveedores_table', 'create_prv_operadores_table', 'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos']);

    foreach (['ver_documentos', 'prv_operadores', 'prv_proveedores', 'plt_bitacoras', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    Storage::fake('local');
    $ahora = now();
    DB::table('sec_usuarios')->insert(['id' => 9, 'name' => 'Rev', 'username' => 'rev', 'password' => 'x', 'type' => 'interno', 'state' => true, 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => 9, 'tipo' => 'independiente', 'razon_social' => 'P', 'documento_fiscal' => '1', 'telefono' => '1', 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    // Toda cuenta de campo es operador (ADR 0101, punto 1): el sujeto de la subida es la fila de
    // `prv_operadores` del titular, nunca `prv_proveedores` directo.
    DB::table('prv_operadores')->insert(['id' => 1, 'proveedor_id' => 1, 'usuario_id' => 9, 'estado' => 'aprobado', 'disponibilidad' => 'disponible', 'created_at' => $ahora, 'updated_at' => $ahora]);
    Auth::guard('interno')->setUser(SecUser::query()->findOrFail(9));
}

function oficinaSubir(array $permisos, array $campos = [], ?UploadedFile $archivo = null): JsonResponse
{
    $peticion = SubirDocumentoDePanelRequest::create('/panel/verificacion/documentos/subir', 'POST', ['sujeto_tipo' => 'operador', 'sujeto_id' => 1, 'tipo' => 'cedula_anverso', ...$campos], [], ['archivo' => $archivo ?? UploadedFile::fake()->image('c.jpg', 900, 600)]);
    $peticion->setContainer(app())->setRedirector(app('redirect'))->validateResolved();
    $controlador = new DocumentosController(oficinaPanel($permisos), app(AlmacenDeMedios::class), app(RegistrarAccesoAMedio::class));

    return $controlador->subir($peticion, app(ResolverSujeto::class), app(CargarDocumento::class));
}

test('subir desde la oficina exige su propio permiso: ver y revisar no alcanzan', function () {
    oficinaMundo();

    expect(fn () => oficinaSubir(['verificacion.documento.ver', 'verificacion.documento.revisar']))->toThrow(HttpException::class)
        ->and(Documento::query()->count())->toBe(0);
});

test('el archivo subido por la oficina queda en revisión y marcado como de la oficina', function () {
    oficinaMundo();

    $respuesta = oficinaSubir(['verificacion.documento.cargar_oficina']);
    $documento = Documento::query()->firstOrFail();

    expect($respuesta->getStatusCode())->toBe(201)
        ->and($respuesta->getData(true))->toMatchArray(['estado' => 'en_revision', 'es_reemplazo' => false])
        ->and($documento->origen_subida)->toBe('oficina')
        ->and($documento->subido_por)->toBe(9);
});

test('subir sobre un documento aprobado crea un reemplazo pendiente y deja vigente al anterior', function () {
    oficinaMundo();
    oficinaSubir(['verificacion.documento.cargar_oficina']);
    Documento::query()->update(['estado' => 'aprobado']);

    $respuesta = oficinaSubir(['verificacion.documento.cargar_oficina']);

    expect($respuesta->getData(true)['es_reemplazo'])->toBeTrue()
        ->and(Documento::query()->where('estado', 'aprobado')->count())->toBe(1)
        ->and(Documento::query()->where('estado', 'en_revision')->whereNotNull('reemplaza_a_id')->count())->toBe(1);
});

test('el ítem del reemplazo pendiente trae la versión vigente para verla al lado', function () {
    oficinaMundo();
    oficinaSubir(['verificacion.documento.cargar_oficina']);
    Documento::query()->update(['estado' => 'aprobado']);
    oficinaSubir(['verificacion.documento.cargar_oficina']);

    $pendiente = Documento::query()->where('estado', 'en_revision')->firstOrFail();
    $item = ItemsDeRevisionDeDocumentos::de($pendiente, true, false);
    $vigente = ItemsDeRevisionDeDocumentos::de(Documento::query()->where('estado', 'aprobado')->firstOrFail(), true, false);

    expect($item['estado_etiqueta'])->toBe(__('proveedores.documentos.reemplazo_pendiente'))
        ->and($item['puede_aprobar'])->toBeTrue()
        ->and($item['vigente']['titulo'])->toBe(__('proveedores.documentos.version_vigente'))
        ->and($item['vigente']['medio'])->toHaveKey('url_miniatura')
        ->and($vigente['vigente'])->toBeNull();
});

test('la subida rechaza el sujeto de otro tipo, un PDF de selfie y un formato no admitido', function () {
    oficinaMundo();
    $permisos = ['verificacion.documento.cargar_oficina'];

    expect(fn () => oficinaSubir($permisos, ['sujeto_tipo' => 'dron']))->toThrow(ValidationException::class)
        ->and(fn () => oficinaSubir($permisos, ['tipo' => 'selfie'], UploadedFile::fake()->create('s.pdf', 10, 'application/pdf')))->toThrow(ValidationException::class)
        ->and(fn () => oficinaSubir($permisos, [], UploadedFile::fake()->create('a.exe', 10, 'application/octet-stream')))->toThrow(ValidationException::class);
});

test('un sujeto que no existe responde 404 sin guardar nada', function () {
    oficinaMundo();

    expect(oficinaSubir(['verificacion.documento.cargar_oficina'], ['sujeto_id' => 999])->getStatusCode())->toBe(404)
        ->and(Documento::query()->count())->toBe(0);
});

test('el permiso de subir desde la oficina es sensible', function () {
    expect(PermisosReservados::esSensible('verificacion.documento.cargar_oficina'))->toBeTrue();
});
