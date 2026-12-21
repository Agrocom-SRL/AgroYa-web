<?php

use App\Dominios\Calificaciones\Contratos\RestriccionesDeCuenta;
use App\Dominios\Compartido\Contratos\Eventos\AvisoDeSujeto;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeAprobacionCambiado;
use App\Dominios\Compartido\Contratos\Eventos\EstadoDeCuentaCambio;
use App\Dominios\Compartido\Dominio\AccionAprobacion;
use App\Dominios\Compartido\Dominio\EstadoAprobacion;
use App\Dominios\Compartido\Dominio\Excepciones\DocumentosIncompletos;
use App\Dominios\Compartido\Dominio\Excepciones\EsperaInvalida;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaDocumentoRechazado;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Seguridad\Contratos\ParticipanteDeEliminacion;
use App\Dominios\Solicitudes\Aplicacion\CambiarEsperaDeCliente;
use App\Dominios\Solicitudes\Aplicacion\CambiarEstadoDeCliente;
use App\Dominios\Solicitudes\Aplicacion\EliminacionDeCliente;
use App\Dominios\Solicitudes\Aplicacion\RecordarDocumentosDeClientes;
use App\Dominios\Solicitudes\Contratos\LecturaDeDatosPropiosDelCliente;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cliente;
use App\Dominios\Verificacion\Aplicacion\RevisarDocumento;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoRechazado;
use App\Dominios\Verificacion\Infraestructura\Eloquent\Documento;
use Database\Seeders\Catalogo\SeguridadSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\Soporte\Autorregistro;
use Tests\Soporte\Esquema;
use Tests\Soporte\SesionDeApp;

/*
 * Verificación de identidad del cliente desde la app (ADR 0046, puntos 13 a 16): estado, selfie con la cámara y documento,
 * contra las rutas y el esquema reales. El administrador (el caso de uso que usa el panel) aprueba o rechaza cada foto; la
 * cuenta de otro cliente no se ve, una foto aprobada no se pisa y el archivo vive en el disco privado, nunca en la respuesta.
 */

const UUID_VERIFICACION = '6f1d0a2e-1f34-4c9f-9a8b-2b7c1d5e0f31';
const ADMIN_VERIFICACION = 9001;

beforeEach(function () {
    RateLimiter::for('registro-publico', fn () => Limit::none());
    Cache::flush();
    Storage::fake('local');
    Event::fake([EstadoDeAprobacionCambiado::class, DocumentoRechazado::class]);

    Esquema::migrar([
        'create_plt_bitacoras_table',
        'create_sec_usuarios_table',
        'create_sec_personas_table',
        'create_sec_roles_table',
        'create_sec_menus_table',
        'create_sec_permisos_table',
        'create_sec_rol_permisos_table',
        'create_sec_usuario_roles_table',
        'create_sec_tokens_dispositivo_table',
        'create_sec_usuario_preferencias_table',
        'create_sec_codigos_verificacion_table',
        'create_sec_eliminaciones_table',
        'create_sol_clientes_table',
        'create_sol_cliente_cambios_estado_table',
        'create_sol_cliente_contactos_table',
        'create_sol_terrenos_table',
        'create_sol_terreno_fotos_table',
        'create_sol_solicitudes_servicio_table',
        'create_prv_documentos_table',
        'agrega_verificacion_de_cliente', 'renombra_prv_documentos_a_ver_documentos',
        'agrega_cuenta_en_espera_a_sol_clientes',
        ...Autorregistro::MIGRACIONES,
    ]);

    foreach (['sec_rol_permisos', 'sec_permisos', 'sec_menus', 'sec_eliminaciones', 'sec_codigos_verificacion', 'ver_documentos', 'sol_cliente_cambios_estado', 'sol_cliente_contactos', 'sol_clientes', 'sec_tokens_dispositivo', 'sec_aceptaciones', 'sec_usuario_roles', 'sec_usuarios', 'sec_personas', 'sec_roles'] as $tabla) {
        DB::table($tabla)->delete();
    }

    (new SeguridadSeeder)->run();
});

/** Registra un cliente con el caso de uso del alta y devuelve su token de dispositivo. */
function clienteConToken(string $usuario, string $telefono): string
{
    Autorregistro::cliente(['email' => "{$usuario}@correo.test", 'nombre' => ucfirst($usuario), 'username' => $usuario, 'password' => 'abcd', 'telefono' => '+591'.$telefono]);

    return SesionDeApp::token($usuario, UUID_VERIFICACION);
}

function fotoDeVerificacion(): UploadedFile
{
    return UploadedFile::fake()->image('foto.jpg', 640, 480);
}

/**
 * Sube la selfie o la cédula. `documento` sin `tipo` sube los dos lados de la cédula (ADR 0098) y devuelve la respuesta del reverso.
 *
 * @param  array<string, mixed>  $extra
 */
function subirVerificacion(string $token, string $que, array $extra = [])
{
    if ($que === 'documento' && ! array_key_exists('tipo', $extra)) {
        subirVerificacion($token, 'documento', ['tipo' => 'cedula_anverso', ...$extra]);

        return subirVerificacion($token, 'documento', ['tipo' => 'cedula_reverso', ...$extra]);
    }

    app('auth')->forgetGuards();

    return test()->call('PUT', "/api/verificacion/{$que}", $extra, [], ['archivo' => fotoDeVerificacion()], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$token}"]);
}

function selfieReciente(): array
{
    return ['capturada_en' => now()->subMinute()->toIso8601String()];
}

function clienteDe(string $usuario): Cliente
{
    return Cliente::query()->where('usuario_id', DB::table('sec_usuarios')->where('username', $usuario)->value('id'))->firstOrFail();
}

it('un cliente nuevo ve su verificación pendiente, con la selfie y el documento por subir', function () {
    $token = clienteConToken('luis.antelo', '70012345');

    comoDispositivo($token)->getJson('/api/verificacion')
        ->assertOk()
        ->assertJsonPath('verificacion.estado', 'pendiente')
        ->assertJsonPath('verificacion.siguiente_paso', 'subir_documentos')
        ->assertJsonPath('verificacion.documentos_faltantes', ['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->assertJsonPath('verificacion.verificada_por_oficina', false)
        ->assertJsonPath('verificacion.documentos', []);
});

it('sin token no hay verificación', function () {
    $this->getJson('/api/verificacion')->assertUnauthorized();
});

it('la selfie exige la hora en que se tomó con la cámara y no acepta una captura vieja ni del futuro', function () {
    $token = clienteConToken('luis.antelo', '70012345');

    subirVerificacion($token, 'selfie')->assertStatus(422)->assertJsonValidationErrors('capturada_en');
    subirVerificacion($token, 'selfie', ['capturada_en' => now()->subMinutes(30)->toIso8601String()])->assertStatus(422)->assertJsonValidationErrors('capturada_en');
    subirVerificacion($token, 'selfie', ['capturada_en' => now()->addHour()->toIso8601String()])->assertStatus(422)->assertJsonValidationErrors('capturada_en');

    expect(Documento::query()->count())->toBe(0);
});

it('sube la selfie y el documento al disco privado, quedan en revisión y la respuesta no trae el archivo', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');

    subirVerificacion($token, 'selfie', selfieReciente())
        ->assertOk()
        ->assertJsonPath('verificacion.siguiente_paso', 'subir_documentos')
        ->assertJsonPath('verificacion.documentos.0.tipo', 'selfie')
        ->assertJsonPath('verificacion.documentos.0.estado', 'en_revision');

    $respuesta = subirVerificacion($token, 'documento')
        ->assertOk()
        ->assertJsonPath('verificacion.siguiente_paso', 'inicio');

    expect($respuesta->getContent())->not->toContain('archivo_ref')->not->toContain('clientes/');

    $documentos = Documento::query()->where('sujeto_tipo', 'cliente')->where('sujeto_id', $cliente->id)->orderBy('id')->get();
    expect($documentos)->toHaveCount(3)
        ->and($documentos[0]->tipo->value)->toBe('selfie')
        ->and($documentos[0]->capturada_en)->not->toBeNull()
        ->and($documentos[1]->tipo->value)->toBe('cedula_anverso')
        ->and($documentos[2]->tipo->value)->toBe('cedula_reverso')
        ->and($documentos[1]->capturada_en)->toBeNull()
        ->and($documentos[0]->archivo_ref)->toStartWith("clientes/{$cliente->id}/documentos/");

    Storage::disk('local')->assertExists($documentos[0]->archivo_ref);
    Storage::disk('local')->assertExists($documentos[1]->archivo_ref);
});

it('el cliente ve la vista previa de lo que envió por URL firmada, igual que el operador (ADR 0073)', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $documento = Documento::query()->firstOrFail();

    $verificacion = comoDispositivo($token)->getJson('/api/verificacion')->assertOk()->json('verificacion');
    $foto = $verificacion['documentos'][0];
    $selfie = collect($verificacion['requisitos'])->firstWhere('tipo', 'selfie');

    expect($foto['id'])->toBe($documento->id)
        ->and($foto['url_miniatura'])->toStartWith('/api/documentos/'.$documento->id.'/vista')->toContain('variante=miniatura')->toContain('signature=')
        ->and($foto['url_media'])->toStartWith('/api/documentos/'.$documento->id.'/vista')->toContain('variante=media')->toContain('signature=')
        ->and($selfie['version_actual']['url_miniatura'])->toBe($foto['url_miniatura'])
        ->and($selfie['puede_subir'])->toBeTrue()
        ->and($selfie['version_actual']['acciones'])->toBe(['puede_reemplazar' => true, 'puede_anular' => true]);

    app('auth')->forgetGuards();
    $this->get($foto['url_media'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
});

it('otra cuenta no ve la vista previa de la foto ajena: sin la firma que solo recibe el dueño, 403', function () {
    $luis = clienteConToken('luis.antelo', '70012345');
    $rosa = clienteConToken('rosa.condori', '70054321');
    subirVerificacion($luis, 'selfie', selfieReciente())->assertOk();
    subirVerificacion($rosa, 'documento', ['tipo' => 'cedula_anverso'])->assertOk();
    $deLuis = Documento::query()->where('sujeto_id', clienteDe('luis.antelo')->id)->firstOrFail();
    $deRosa = Documento::query()->where('sujeto_id', clienteDe('rosa.condori')->id)->firstOrFail();

    $deRosaVe = comoDispositivo($rosa)->getJson('/api/verificacion')->assertOk()->json('verificacion.documentos');
    expect(collect($deRosaVe)->pluck('id')->all())->toBe([$deRosa->id]);

    app('auth')->forgetGuards();
    // Con su token pero sin firma, o cambiando el id en su propia URL firmada, no llega a la foto de Luis.
    comoDispositivo($rosa)->get('/api/documentos/'.$deLuis->id.'/vista?variante=media')->assertForbidden();
    app('auth')->forgetGuards();
    $this->get(str_replace('/documentos/'.$deRosa->id.'/', '/documentos/'.$deLuis->id.'/', $deRosaVe[0]['url_media']))->assertForbidden();
});

it('una foto nueva reemplaza a la que nadie revisó: la anterior queda anulada y no sale en la lista', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $primera = Documento::query()->firstOrFail();

    subirVerificacion($token, 'selfie', selfieReciente())->assertOk()->assertJsonCount(1, 'verificacion.documentos');

    expect(Documento::query()->count())->toBe(2)
        ->and($primera->refresh()->estado->value)->toBe('anulado')
        ->and($primera->anulado_en)->not->toBeNull()
        ->and(Documento::query()->where('estado', 'en_revision')->count())->toBe(1);
    // El archivo anulado se conserva para la auditoría; se borra con la cuenta.
    Storage::disk('local')->assertExists($primera->archivo_ref);
});

it('con una foto ya aprobada, la nueva queda pendiente de verificación y la vigente sigue valiendo', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $vigente = Documento::query()->firstOrFail();
    app(RevisarDocumento::class)->aprobar($vigente->id, ADMIN_VERIFICACION);

    $respuesta = subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $pendiente = Documento::query()->where('estado', 'en_revision')->firstOrFail();

    expect($pendiente->reemplaza_a_id)->toBe($vigente->id)
        ->and($vigente->refresh()->estado->value)->toBe('aprobado');

    $selfie = collect($respuesta->json('verificacion.requisitos'))->firstWhere('tipo', 'selfie');

    expect($selfie['estado'])->toBe('aprobado')
        ->and($selfie['vigente']['id'])->toBe($vigente->id)
        ->and($selfie['reemplazo_pendiente']['id'])->toBe($pendiente->id)
        ->and($selfie['reemplazo_pendiente']['version'])->toBe('pendiente_verificacion')
        ->and($selfie['reemplazo_pendiente']['acciones'])->toBe(['puede_reemplazar' => true, 'puede_anular' => true])
        ->and($selfie['vigente']['acciones']['puede_anular'])->toBeFalse()
        ->and($selfie['vigente']['url_miniatura'])->toContain('/api/documentos/'.$vigente->id.'/vista')->toContain('signature=');
});

it('al aprobar el reemplazo, la anterior pasa a archivada; al rechazarlo, la vigente se queda', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $vigente = Documento::query()->firstOrFail();
    app(RevisarDocumento::class)->aprobar($vigente->id, ADMIN_VERIFICACION);

    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $rechazado = Documento::query()->where('estado', 'en_revision')->firstOrFail();
    app(RevisarDocumento::class)->rechazar($rechazado->id, ADMIN_VERIFICACION, 'Borrosa');

    $selfie = collect(comoDispositivo($token)->getJson('/api/verificacion')->assertOk()->json('verificacion.requisitos'))->firstWhere('tipo', 'selfie');

    expect($vigente->refresh()->estado->value)->toBe('aprobado')
        ->and($selfie['reemplazo_pendiente'])->toBeNull()
        ->and($selfie['reemplazo_rechazado']['motivo_rechazo'])->toBe('Borrosa');

    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $nuevo = Documento::query()->where('estado', 'en_revision')->firstOrFail();
    app(RevisarDocumento::class)->aprobar($nuevo->id, ADMIN_VERIFICACION);

    expect($vigente->refresh()->estado->value)->toBe('archivado')
        ->and($vigente->archivado_en)->not->toBeNull()
        ->and($nuevo->refresh()->estado->value)->toBe('aprobado')
        ->and($nuevo->revisado_por)->toBe(ADMIN_VERIFICACION);
});

it('anular: un reemplazo pendiente siempre; una primera foto solo con la cuenta sin aprobar; la vigente nunca', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $primera = Documento::query()->firstOrFail();

    // Cuenta sin aprobar: se puede retirar la primera foto.
    comoDispositivo($token)->deleteJson("/api/verificacion/documentos/{$primera->id}")->assertOk();
    expect($primera->refresh()->estado->value)->toBe('anulado');

    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $vigente = Documento::query()->where('estado', 'en_revision')->firstOrFail();
    app(RevisarDocumento::class)->aprobar($vigente->id, ADMIN_VERIFICACION);
    app(CambiarEstadoDeCliente::class)->aprobar($cliente->id, ADMIN_VERIFICACION, 'Verificado en la oficina');

    // Cuenta aprobada: la vigente no se anula (422) y un documento ajeno es 404.
    comoDispositivo($token)->deleteJson("/api/verificacion/documentos/{$vigente->id}")->assertStatus(422);
    comoDispositivo($token)->deleteJson('/api/verificacion/documentos/999999')->assertNotFound();

    // El reemplazo pendiente sí se retira, aunque la cuenta esté aprobada, y la vigente sigue.
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    $reemplazo = Documento::query()->where('estado', 'en_revision')->firstOrFail();
    comoDispositivo($token)->deleteJson("/api/verificacion/documentos/{$reemplazo->id}")->assertOk();

    expect($reemplazo->refresh()->estado->value)->toBe('anulado')
        ->and($vigente->refresh()->estado->value)->toBe('aprobado')
        ->and($cliente->refresh()->estado)->toBe(EstadoAprobacion::Aprobado);
});

it('el rechazo de una foto avisa a la cuenta con el motivo y la foto se sube de nuevo', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    subirVerificacion($token, 'documento')->assertOk();
    $selfie = Documento::query()->where('tipo', 'selfie')->firstOrFail();

    app(RevisarDocumento::class)->rechazar($selfie->id, ADMIN_VERIFICACION, 'La selfie sale borrosa');

    Event::assertDispatched(DocumentoRechazado::class, fn (DocumentoRechazado $evento): bool => $evento->documentoId === $selfie->id
        && $evento->motivo === 'La selfie sale borrosa'
        && $evento->usuariosDestinatarios === [clienteDe('luis.antelo')->usuario_id]);

    comoDispositivo($token)->getJson('/api/verificacion')
        ->assertOk()
        ->assertJsonPath('verificacion.siguiente_paso', 'subir_documentos')
        ->assertJsonPath('verificacion.documentos_faltantes', ['selfie', 'cedula_anverso', 'cedula_reverso'])
        ->assertJsonFragment(['tipo' => 'selfie', 'estado' => 'rechazado', 'motivo_rechazo' => 'La selfie sale borrosa']);

    subirVerificacion($token, 'selfie', selfieReciente())->assertOk()->assertJsonPath('verificacion.siguiente_paso', 'inicio');
});

it('una cuenta rechazada que completa lo observado vuelve sola a la cola de revisión', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    subirVerificacion($token, 'documento')->assertOk();
    app(RevisarDocumento::class)->rechazar(Documento::query()->where('tipo', 'selfie')->firstOrFail()->id, ADMIN_VERIFICACION, 'Borrosa');
    app(CambiarEstadoDeCliente::class)->ejecutar($cliente->id, AccionAprobacion::Rechazar, 'Selfie borrosa', ADMIN_VERIFICACION);

    comoDispositivo($token)->getJson('/api/verificacion')
        ->assertOk()
        ->assertJsonPath('verificacion.estado', 'rechazado')
        ->assertJsonPath('verificacion.siguiente_paso', 'corregir')
        ->assertJsonPath('verificacion.motivo_rechazo', 'Selfie borrosa');

    subirVerificacion($token, 'selfie', selfieReciente())
        ->assertOk()
        ->assertJsonPath('verificacion.estado', 'pendiente')
        ->assertJsonPath('verificacion.siguiente_paso', 'inicio');

    expect($cliente->refresh()->estado)->toBe(EstadoAprobacion::Pendiente);
    Event::assertDispatched(EstadoDeAprobacionCambiado::class, fn (EstadoDeAprobacionCambiado $evento): bool => $evento->accion === AccionAprobacion::Reenviar);
});

it('el cliente ve y sube solo lo suyo: la verificación de otro no aparece', function () {
    $luis = clienteConToken('luis.antelo', '70012345');
    $rosa = clienteConToken('rosa.condori', '70054321');
    subirVerificacion($luis, 'selfie', selfieReciente())->assertOk();

    comoDispositivo($rosa)->getJson('/api/verificacion')->assertOk()->assertJsonPath('verificacion.documentos', []);

    subirVerificacion($rosa, 'documento', ['tipo' => 'cedula_anverso'])->assertOk();
    expect(Documento::query()->where('sujeto_id', clienteDe('rosa.condori')->id)->count())->toBe(1)
        ->and(Documento::query()->where('sujeto_id', clienteDe('luis.antelo')->id)->count())->toBe(1);
});

it('el administrador no aprueba al cliente sin su verificación salvo con el motivo de la comprobación en persona', function () {
    clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');
    $cambiar = app(CambiarEstadoDeCliente::class);

    expect(fn () => $cambiar->aprobar($cliente->id, ADMIN_VERIFICACION))->toThrow(DocumentosIncompletos::class)
        ->and($cliente->refresh()->estado)->toBe(EstadoAprobacion::Pendiente);

    $aprobado = $cambiar->aprobar($cliente->id, ADMIN_VERIFICACION, 'Vino a la oficina con su carnet');

    expect($aprobado->estado)->toBe(EstadoAprobacion::Aprobado)
        ->and($aprobado->verificada_por_oficina_en)->not->toBeNull()
        ->and($aprobado->verificada_por_oficina_por)->toBe(ADMIN_VERIFICACION)
        ->and($aprobado->verificada_por_oficina_motivo)->toBe('Vino a la oficina con su carnet');
});

it('la cuenta verificada por la oficina completa su selfie y su documento sin perder la aprobación', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    app(CambiarEstadoDeCliente::class)->aprobar(clienteDe('luis.antelo')->id, ADMIN_VERIFICACION, 'Verificado en la oficina');

    comoDispositivo($token)->getJson('/api/verificacion')
        ->assertOk()
        ->assertJsonPath('verificacion.estado', 'aprobado')
        ->assertJsonPath('verificacion.siguiente_paso', 'listo')
        ->assertJsonPath('verificacion.verificada_por_oficina', true)
        ->assertJsonPath('verificacion.documentos_faltantes', ['selfie', 'cedula_anverso', 'cedula_reverso']);

    subirVerificacion($token, 'selfie', selfieReciente())->assertOk()->assertJsonPath('verificacion.estado', 'aprobado');
    subirVerificacion($token, 'documento')->assertOk();

    foreach (Documento::query()->get() as $documento) {
        app(RevisarDocumento::class)->aprobar($documento->id, ADMIN_VERIFICACION);
    }

    comoDispositivo($token)->getJson('/api/verificacion')
        ->assertOk()
        ->assertJsonPath('verificacion.verificada_por_oficina', false)
        ->assertJsonPath('verificacion.documentos_faltantes', []);
});

it('con la verificación aprobada se aprueba al cliente sin marca de la oficina y ya no hay nada que subir', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    subirVerificacion($token, 'documento')->assertOk();
    foreach (Documento::query()->get() as $documento) {
        app(RevisarDocumento::class)->aprobar($documento->id, ADMIN_VERIFICACION);
    }

    $aprobado = app(CambiarEstadoDeCliente::class)->aprobar(clienteDe('luis.antelo')->id, ADMIN_VERIFICACION);

    expect($aprobado->estado)->toBe(EstadoAprobacion::Aprobado)->and($aprobado->verificada_por_oficina_en)->toBeNull();

    // Una foto nueva con la cuenta aprobada es un reemplazo pendiente: no cambia el estado de la cuenta ni lo que sigue.
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    comoDispositivo($token)->getJson('/api/verificacion')->assertOk()->assertJsonPath('verificacion.siguiente_paso', 'listo')->assertJsonPath('verificacion.estado', 'aprobado');
});

it('una cuenta suspendida no sube fotos', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');
    $cambiar = app(CambiarEstadoDeCliente::class);
    $cambiar->aprobar($cliente->id, ADMIN_VERIFICACION, 'Verificado en la oficina');
    $cambiar->suspender($cliente->id, 'Fraude', ADMIN_VERIFICACION);

    subirVerificacion($token, 'documento')->assertStatus(422);

    expect(Documento::query()->count())->toBe(0);
});

it('al eliminar la cuenta se borran la selfie y el documento, con sus archivos', function () {
    $token = clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    subirVerificacion($token, 'documento')->assertOk();
    $archivos = Documento::query()->pluck('archivo_ref')->all();

    expect(app(EliminacionDeCliente::class))->toBeInstanceOf(ParticipanteDeEliminacion::class);
    app(EliminacionDeCliente::class)->anonimizar($cliente->usuario_id);

    expect(DB::table('ver_documentos')->count())->toBe(0);
    foreach ($archivos as $archivo) {
        Storage::disk('local')->assertMissing($archivo);
    }
});

it('el aviso de una foto rechazada lleva el documento y el motivo, y va a la cuenta del cliente', function () {
    $evento = new DocumentoRechazado(41, 'cliente', 7, 'documento_identidad', 'No se lee el número', [12]);
    $armada = (new ReglaDocumentoRechazado)->armar($evento);

    expect($armada->tipo)->toBe(TipoNotificacion::VerificacionRechazada)
        ->and($armada->claveEvento)->toBe('verificacion_rechazada:41')
        ->and($armada->parametros['motivo'])->toBe('No se lee el número')
        ->and($armada->parametros['documento'])->toContain('documento de identidad')
        ->and($armada->recursoId)->toBe(41);
});

// ── Cuenta en espera, recordatorio de documentos y estado en vivo (ADR 0066) ────────────────────

/** Una «restricciones» de mentira: estas pruebas no migran las tablas de calificaciones. */
function sinRestricciones(): void
{
    app()->instance(RestriccionesDeCuenta::class, new class implements RestriccionesDeCuenta
    {
        public function exigirSinRestriccion(int $usuarioId): void {}

        public function restriccionVigente(int $usuarioId): ?array
        {
            return null;
        }

        public function tienePrioridadBaja(int $usuarioId): bool
        {
            return false;
        }

        public function resumenDeLaCuenta(int $usuarioId): array
        {
            return ['puntos_90d' => 0, 'nivel' => 'ninguno', 'restriccion' => null];
        }
    });
}

it('al aprobar por la oficina sale el primer recordatorio, y el periódico es idempotente, cada tres días y se detiene al subir todo', function () {
    Event::fake([AvisoDeSujeto::class, EstadoDeCuentaCambio::class, EstadoDeAprobacionCambiado::class, DocumentoRechazado::class]);
    $token = clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');
    app(CambiarEstadoDeCliente::class)->aprobar($cliente->id, ADMIN_VERIFICACION, 'Verificado en la oficina');

    Event::assertDispatched(AvisoDeSujeto::class, fn (AvisoDeSujeto $aviso) => $aviso->tipo === 'documentos_pendientes' && $aviso->claveEvento === "documentos_pendientes:cliente-{$cliente->id}:1" && $aviso->usuarios === [$cliente->usuario_id]);
    Event::assertDispatched(EstadoDeCuentaCambio::class, fn (EstadoDeCuentaCambio $hecho) => $hecho->motivo === EstadoDeCuentaCambio::APROBACION && $hecho->estado === 'aprobado' && ! $hecho->documentosCompletos);

    $inicio = Carbon::now();
    $recordar = app(RecordarDocumentosDeClientes::class);

    expect($recordar->ejecutar($inicio))->toBe(0)
        ->and($recordar->ejecutar($inicio->copy()->addDays(3)))->toBe(1)
        ->and($recordar->ejecutar($inicio->copy()->addDays(3)))->toBe(0);

    // Sube todo lo que le faltaba: aunque esté en revisión, ya no hay nada que recordarle.
    subirVerificacion($token, 'selfie', selfieReciente())->assertOk();
    subirVerificacion($token, 'documento')->assertOk()->assertJsonPath('verificacion.siguiente_paso', 'inicio');

    expect($recordar->ejecutar($inicio->copy()->addDays(30)))->toBe(0);
    Event::assertDispatched(EstadoDeCuentaCambio::class, fn (EstadoDeCuentaCambio $hecho) => $hecho->motivo === EstadoDeCuentaCambio::DOCUMENTOS && $hecho->documentosCompletos);
});

it('el recordatorio no llega a quien no lo necesita: aprobado sin marca de la oficina o pendiente', function () {
    clienteConToken('luis.antelo', '70012345');
    $recordar = app(RecordarDocumentosDeClientes::class);

    expect($recordar->ejecutar(Carbon::now()->addDays(10)))->toBe(0);

    DB::table('sol_clientes')->update(['estado' => 'aprobado']);

    expect($recordar->ejecutar(Carbon::now()->addDays(10)))->toBe(0);
});

it('poner al cliente en espera exige motivo, avisa a la cuenta y a la app abierta, y no toca su aprobación', function () {
    Event::fake([AvisoDeSujeto::class, EstadoDeCuentaCambio::class, EstadoDeAprobacionCambiado::class, DocumentoRechazado::class]);
    clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');
    $cambiar = app(CambiarEsperaDeCliente::class);
    app(CambiarEstadoDeCliente::class)->aprobar($cliente->id, ADMIN_VERIFICACION, 'Verificado en la oficina');

    expect(fn () => $cambiar->poner($cliente->id, '  ', ADMIN_VERIFICACION))->toThrow(EsperaInvalida::class)
        ->and(fn () => $cambiar->quitar($cliente->id, 'Motivo', ADMIN_VERIFICACION))->toThrow(EsperaInvalida::class);

    $cambiar->poner($cliente->id, 'Pidió pausar sus pedidos', ADMIN_VERIFICACION);
    $cliente->refresh();

    expect($cliente->en_espera_desde)->not->toBeNull()
        ->and($cliente->en_espera_por)->toBe(ADMIN_VERIFICACION)
        ->and($cliente->en_espera_motivo)->toBe('Pidió pausar sus pedidos')
        ->and($cliente->estado)->toBe(EstadoAprobacion::Aprobado)
        ->and(fn () => $cambiar->poner($cliente->id, 'Otra vez', ADMIN_VERIFICACION))->toThrow(EsperaInvalida::class);
    Event::assertDispatched(AvisoDeSujeto::class, fn (AvisoDeSujeto $aviso) => $aviso->tipo === 'cuenta_en_espera' && $aviso->usuarios === [$cliente->usuario_id]);
    Event::assertDispatched(EstadoDeCuentaCambio::class, fn (EstadoDeCuentaCambio $hecho) => $hecho->motivo === EstadoDeCuentaCambio::EN_ESPERA && $hecho->enEspera);

    $cambiar->quitar($cliente->id, 'Ya puede publicar', ADMIN_VERIFICACION);

    expect($cliente->refresh()->en_espera_desde)->toBeNull()->and($cliente->en_espera_motivo)->toBeNull();
    Event::assertDispatched(AvisoDeSujeto::class, fn (AvisoDeSujeto $aviso) => $aviso->tipo === 'cuenta_fuera_de_espera');
});

it('los datos propios del cliente dicen si está en espera y si puede publicar, calculado por el servidor', function () {
    sinRestricciones();
    clienteConToken('luis.antelo', '70012345');
    $cliente = clienteDe('luis.antelo');
    $lectura = app(LecturaDeDatosPropiosDelCliente::class);

    expect($lectura->de($cliente->usuario_id)->puedePublicar)->toBeFalse();

    app(CambiarEstadoDeCliente::class)->aprobar($cliente->id, ADMIN_VERIFICACION, 'Verificado en la oficina');
    expect($lectura->de($cliente->usuario_id))->toMatchObject(['puedePublicar' => true, 'enEsperaDesde' => null, 'verificadaPorOficina' => true]);

    app(CambiarEsperaDeCliente::class)->poner($cliente->id, 'Revisión', ADMIN_VERIFICACION);

    expect($lectura->de($cliente->usuario_id))->toMatchObject(['puedePublicar' => false, 'enEsperaMotivo' => 'Revisión', 'estado' => 'aprobado']);
});
