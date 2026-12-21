<?php

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\TipoDocumento;
use App\Dominios\Verificacion\Aplicacion\CargarDocumento;
use App\Dominios\Verificacion\Aplicacion\RevisarDocumento;
use App\Dominios\Verificacion\Contratos\DocumentoInvalido;
use App\Dominios\Verificacion\Contratos\VersionesDeDocumentos;
use App\Dominios\Verificacion\Dominio\EstadoDocumento;
use App\Dominios\Verificacion\Dominio\Excepciones\RegistroInvalido;
use App\Dominios\Verificacion\Dominio\ReglasDeVersionesDeDocumento;
use App\Dominios\Verificacion\Dominio\TipoSujeto;
use App\Dominios\Verificacion\Dominio\TransicionesDocumento;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Versiones de un documento (ADR 0073) contra el esquema real: la subida con una vigente queda pendiente y no la pisa, aprobar el
 * reemplazo archiva a la vigente, rechazarlo la deja, anular según la cuenta, la oficina como origen, las páginas y la vista previa firmada.
 */

uses(TestCase::class);

const VD_TITULAR = 901;
const VD_OPERADOR_USUARIO = 902;
const VD_ADMIN = 903;
const VD_OPERADOR = 21;

function vdArchivo(string $nombre = 'cedula.jpg'): UploadedFile
{
    return new UploadedFile(__DIR__.'/../../Fixtures/documentos/cedula.jpg', $nombre, null, null, true);
}

function vdSube(string $tipo = 'cedula_anverso', string $origen = 'usuario', int $pagina = 1): Documento
{
    return app(CargarDocumento::class)->ejecutar(TipoSujeto::Operador, VD_OPERADOR, TipoDocumento::from($tipo), vdArchivo(), null, VD_OPERADOR_USUARIO, null, $origen, $pagina);
}

function vdApruebaOperador(): void
{
    DB::table('prv_operadores')->where('id', VD_OPERADOR)->update(['estado' => 'aprobado']);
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
        'agrega_cuenta_en_espera_a_prv_proveedores',
        'create_prv_documentos_table', 'renombra_prv_documentos_a_ver_documentos',
        'create_prv_cambios_estado_table',
    ]);

    foreach (['prv_cambios_estado', 'ver_documentos', 'prv_operadores', 'prv_proveedores', 'sec_usuarios'] as $tabla) {
        DB::table($tabla)->delete();
    }

    $ahora = now();
    DB::table('prv_proveedores')->insert(['id' => 1, 'usuario_titular_id' => VD_TITULAR, 'tipo' => 'tercero', 'razon_social' => 'Proveedor', 'documento_fiscal' => '1111', 'telefono' => null, 'estado' => 'aprobado', 'created_at' => $ahora, 'updated_at' => $ahora]);
    DB::table('prv_operadores')->insert([
        'id' => VD_OPERADOR, 'proveedor_id' => 1, 'usuario_id' => VD_OPERADOR_USUARIO, 'licencia_numero' => 'RPA-1', 'licencia_vence' => '2027-12-31', 'categoria_habilitacion' => 'RPAS',
        'estado' => 'pendiente', 'created_at' => $ahora, 'updated_at' => $ahora,
    ]);

    Storage::fake('local');
    Event::fake([AvisoDeSujeto::class, EstadoDeCuentaCambio::class]);
});

test('las reglas puras: subir con vigente queda pendiente; anular depende de la cuenta; la historia no se reemplaza', function () {
    expect(ReglasDeVersionesDeDocumento::subidaQuedaPendiente(true))->toBeTrue()
        ->and(ReglasDeVersionesDeDocumento::subidaQuedaPendiente(false))->toBeFalse()
        ->and(ReglasDeVersionesDeDocumento::puedeAnular(EstadoDocumento::EnRevision, false, false))->toBeTrue()
        ->and(ReglasDeVersionesDeDocumento::puedeAnular(EstadoDocumento::EnRevision, false, true))->toBeFalse()
        ->and(ReglasDeVersionesDeDocumento::puedeAnular(EstadoDocumento::EnRevision, true, true))->toBeTrue()
        ->and(ReglasDeVersionesDeDocumento::puedeAnular(EstadoDocumento::Aprobado, true, false))->toBeFalse()
        ->and(ReglasDeVersionesDeDocumento::puedeReemplazar(EstadoDocumento::Aprobado))->toBeTrue()
        ->and(ReglasDeVersionesDeDocumento::puedeReemplazar(EstadoDocumento::Archivado))->toBeFalse()
        ->and(ReglasDeVersionesDeDocumento::puedeReemplazar(EstadoDocumento::Anulado))->toBeFalse();
});

test('las transiciones: anular solo lo que espera revisión y archivar solo lo aprobado', function () {
    expect(TransicionesDocumento::permitida(EstadoDocumento::EnRevision, EstadoDocumento::Anulado))->toBeTrue()
        ->and(TransicionesDocumento::permitida(EstadoDocumento::Aprobado, EstadoDocumento::Archivado))->toBeTrue()
        ->and(TransicionesDocumento::permitida(EstadoDocumento::Aprobado, EstadoDocumento::Anulado))->toBeFalse()
        ->and(TransicionesDocumento::permitida(EstadoDocumento::Rechazado, EstadoDocumento::Anulado))->toBeFalse()
        ->and(TransicionesDocumento::permitida(EstadoDocumento::Archivado, EstadoDocumento::Aprobado))->toBeFalse()
        ->and(TransicionesDocumento::permitida(EstadoDocumento::Anulado, EstadoDocumento::EnRevision))->toBeFalse();
});

test('sin vigente, subir de nuevo anula la versión sin revisar y deja una sola esperando', function () {
    $primera = vdSube();
    $segunda = vdSube();

    expect($primera->refresh()->estado)->toBe(EstadoDocumento::Anulado)
        ->and($primera->anulado_por)->toBe(VD_OPERADOR_USUARIO)
        ->and($segunda->estado)->toBe(EstadoDocumento::EnRevision)
        ->and($segunda->reemplaza_a_id)->toBeNull()
        ->and($segunda->origen_subida)->toBe('usuario');
});

test('con vigente, subir deja un reemplazo pendiente y la vigente sigue; otra subida anula solo el reemplazo anterior', function () {
    $vigente = vdSube();
    app(RevisarDocumento::class)->aprobar($vigente->id, VD_ADMIN);

    $uno = vdSube();
    $dos = vdSube();

    expect($vigente->refresh()->estado)->toBe(EstadoDocumento::Aprobado)
        ->and($uno->refresh()->estado)->toBe(EstadoDocumento::Anulado)
        ->and($dos->reemplaza_a_id)->toBe($vigente->id)
        ->and($dos->estado)->toBe(EstadoDocumento::EnRevision);
});

test('aprobar el reemplazo archiva a la vigente y no toca el estado de la cuenta; rechazarlo deja la vigente', function () {
    vdApruebaOperador();
    $vigente = vdSube();
    app(RevisarDocumento::class)->aprobar($vigente->id, VD_ADMIN);

    $malo = vdSube();
    app(RevisarDocumento::class)->rechazar($malo->id, VD_ADMIN, 'Ilegible');

    expect($vigente->refresh()->estado)->toBe(EstadoDocumento::Aprobado)
        ->and($malo->refresh()->estado)->toBe(EstadoDocumento::Rechazado);

    $bueno = vdSube();
    app(RevisarDocumento::class)->aprobar($bueno->id, VD_ADMIN);

    expect($vigente->refresh()->estado)->toBe(EstadoDocumento::Archivado)
        ->and($vigente->archivado_en)->not->toBeNull()
        ->and($bueno->refresh()->estado)->toBe(EstadoDocumento::Aprobado)
        ->and($bueno->revisado_por)->toBe(VD_ADMIN)
        ->and(DB::table('prv_operadores')->where('id', VD_OPERADOR)->value('estado'))->toBe('aprobado');
});

test('el resumen por requisito trae la vigente, el reemplazo pendiente, las acciones y URL firmadas de vista previa', function () {
    vdApruebaOperador();
    $vigente = vdSube();
    app(RevisarDocumento::class)->aprobar($vigente->id, VD_ADMIN);
    $pendiente = vdSube();

    $requisitos = collect(app(VersionesDeDocumentos::class)->resumen('operador', VD_OPERADOR));
    $anverso = $requisitos->firstWhere('tipo', 'cedula_anverso');

    expect($requisitos->pluck('tipo')->all())->toEqual(['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->and($requisitos->firstWhere('tipo', 'selfie'))->toMatchArray(['estado' => 'sin_subir', 'vigente' => null, 'version_actual' => null, 'obligatorio' => true])
        ->and($anverso['estado'])->toBe('aprobado')
        ->and($anverso['vigente']['id'])->toBe($vigente->id)
        ->and($anverso['vigente']['acciones'])->toBe(['puede_reemplazar' => true, 'puede_anular' => false])
        ->and($anverso['reemplazo_pendiente']['id'])->toBe($pendiente->id)
        ->and($anverso['reemplazo_pendiente']['acciones'])->toBe(['puede_reemplazar' => true, 'puede_anular' => true])
        ->and($anverso['reemplazo_pendiente']['es_reemplazo'])->toBeTrue()
        ->and($anverso['version_actual']['id'])->toBe($vigente->id)
        ->and($anverso['vigente']['url_miniatura'])->toStartWith('/api/documentos/'.$vigente->id.'/vista?')->toContain('variante=miniatura')->toContain('signature=')
        ->and(json_encode($anverso))->not->toContain('archivo_ref');
});

test('anular: una primera versión solo con la cuenta sin aprobar; un reemplazo siempre; un documento ajeno es 404', function () {
    $versiones = app(VersionesDeDocumentos::class);
    $primera = vdSube();

    $versiones->anular('operador', VD_OPERADOR, $primera->id, VD_OPERADOR_USUARIO);
    expect($primera->refresh()->estado)->toBe(EstadoDocumento::Anulado);

    $vigente = vdSube();
    app(RevisarDocumento::class)->aprobar($vigente->id, VD_ADMIN);
    vdApruebaOperador();

    expect(fn () => $versiones->anular('operador', VD_OPERADOR, $vigente->id, VD_OPERADOR_USUARIO))->toThrow(DocumentoInvalido::class);

    $reemplazo = vdSube();
    $versiones->anular('operador', VD_OPERADOR, $reemplazo->id, VD_OPERADOR_USUARIO);

    expect($reemplazo->refresh()->estado)->toBe(EstadoDocumento::Anulado)
        ->and($vigente->refresh()->estado)->toBe(EstadoDocumento::Aprobado);

    try {
        $versiones->anular('operador', VD_OPERADOR, 99999, VD_OPERADOR_USUARIO);
    } catch (DocumentoInvalido $excepcion) {
        expect($excepcion->esAjeno)->toBeTrue();
    }
});

test('lo subido por la oficina queda marcado y con quién lo subió', function () {
    $documento = vdSube(origen: 'oficina');

    expect($documento->origen_subida)->toBe('oficina')
        ->and($documento->subido_por)->toBe(VD_OPERADOR_USUARIO);
});

test('una página que el requisito no admite se rechaza; con varias páginas cada una es su propia versión', function () {
    expect(fn () => vdSube(pagina: 2))->toThrow(RegistroInvalido::class);

    config(['proveedores.paginas_por_requisito.cedula_anverso' => 2]);
    $uno = vdSube(pagina: 1);
    $dos = vdSube(pagina: 2);

    expect($uno->refresh()->estado)->toBe(EstadoDocumento::EnRevision)
        ->and($dos->estado)->toBe(EstadoDocumento::EnRevision);

    $paginas = collect(app(VersionesDeDocumentos::class)->resumen('operador', VD_OPERADOR))->where('tipo', 'cedula_anverso')->pluck('pagina')->all();

    expect($paginas)->toEqual([1, 2]);
});

test('la vista previa firmada sirve el derivado y rechaza una firma ajena', function () {
    $documento = vdSube();
    $url = app(VersionesDeDocumentos::class)->resumen('operador', VD_OPERADOR)[1]['version_actual']['url_media'];

    expect($url)->toContain('/vista');

    // El JPEG del fixture es una imagen nativa: se sirve el original (aún sin derivado) con cabeceras seguras.
    $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
    $this->get('/api/documentos/'.$documento->id.'/vista?variante=media')->assertForbidden();
    $this->get($url.'x')->assertForbidden();
});
