<?php

use App\Dominios\Legal\Aplicacion\GuardarBorradorDeDocumento;
use App\Dominios\Legal\Aplicacion\PublicarVersionDeDocumento;
use App\Dominios\Legal\Dominio\Excepciones\VersionYaPublicada;
use App\Dominios\Legal\Infraestructura\DocumentosLegalesPublicosEloquent;
use App\Dominios\Legal\Infraestructura\Eloquent\LegDocumento;
use App\Dominios\Legal\Infraestructura\Eloquent\LegVersion;
use App\Dominios\Seguridad\Contratos\ConstanciaDeRegistro;
use App\Dominios\Seguridad\Contratos\TipoCuenta;
use App\Dominios\Seguridad\Infraestructura\AceptacionesLegalesEloquent;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecAceptacion;
use Illuminate\Support\Facades\DB;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Documentos legales versionados (ADR 0099 punto 7): publicar crea una versión nueva sin tocar la anterior,
 * la vigente es siempre la última publicada, y la constancia de aceptación guarda la versión aceptada.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar(['create_leg_documentos_table', 'create_leg_versiones_table', 'create_plt_bitacoras_table']);

    foreach (['leg_versiones', 'leg_documentos', 'plt_bitacoras'] as $tabla) {
        DB::table($tabla)->delete();
    }
});

test('guardar un borrador dos veces seguidas actualiza el mismo borrador, no crea dos', function () {
    $documento = LegDocumento::query()->create(['clave' => 'terminos', 'nombre' => 'Términos y condiciones']);

    $guardar = new GuardarBorradorDeDocumento;
    $v1 = $guardar->ejecutar('terminos', ['titulo' => 'Primero', 'introduccion' => [], 'secciones' => []]);
    $v2 = $guardar->ejecutar('terminos', ['titulo' => 'Segundo', 'introduccion' => [], 'secciones' => []]);

    expect($v2->id)->toBe($v1->id);
    expect($v2->fresh()->contenido['titulo'])->toBe('Segundo');
    expect(LegVersion::query()->where('documento_id', $documento->id)->count())->toBe(1);
});

test('publicar crea una versión inmutable sin tocar la anterior, y vigente es la última publicada', function () {
    LegDocumento::query()->create(['clave' => 'terminos', 'nombre' => 'Términos y condiciones']);

    $guardar = new GuardarBorradorDeDocumento;
    $publicar = new PublicarVersionDeDocumento;
    $lector = new DocumentosLegalesPublicosEloquent;

    $v1 = $guardar->ejecutar('terminos', ['titulo' => 'Versión uno', 'introduccion' => [], 'secciones' => []]);
    $publicar->ejecutar($v1->id, autorId: 1, vigenteDesde: '2026-01-01');

    expect($lector->vigente('terminos')?->version)->toBe($v1->version);
    expect($lector->vigente('terminos')?->contenido['titulo'])->toBe('Versión uno');

    // Un borrador nuevo no toca la versión ya publicada.
    $v2 = $guardar->ejecutar('terminos', ['titulo' => 'Versión dos', 'introduccion' => [], 'secciones' => []]);
    expect($v2->id)->not->toBe($v1->id);
    expect($v2->version)->not->toBe($v1->version);
    expect($lector->vigente('terminos')?->version)->toBe($v1->version);
    expect($v1->fresh()->contenido['titulo'])->toBe('Versión uno');

    // Publicar la nueva la vuelve vigente; la primera sigue intacta.
    $publicar->ejecutar($v2->id, autorId: 1, vigenteDesde: '2026-02-01');
    expect($lector->vigente('terminos')?->version)->toBe($v2->version);
    expect($v1->fresh()->contenido['titulo'])->toBe('Versión uno');
    expect($v1->fresh()->publicada_en)->not->toBeNull();

    // Una versión ya publicada no se vuelve a publicar ni a editar.
    expect(fn () => $publicar->ejecutar($v1->id, autorId: 1))->toThrow(VersionYaPublicada::class);
    expect(fn () => $guardar->editar($v1->id, ['titulo' => 'otra cosa']))->toThrow(VersionYaPublicada::class);
});

test('un documento sin ninguna versión publicada no tiene vigente', function () {
    LegDocumento::query()->create(['clave' => 'soporte', 'nombre' => 'Soporte']);

    expect((new DocumentosLegalesPublicosEloquent)->vigente('soporte'))->toBeNull();
});

test('registrar la aceptación de una cuenta nueva guarda la versión de leg_versiones que aceptó', function () {
    Esquema::migrar(['create_sec_usuarios_table', 'create_sec_aceptaciones_table', 'agrega_version_legal_a_sec_aceptaciones']);
    DB::table('sec_aceptaciones')->delete();
    DB::table('sec_usuarios')->delete();

    $terminos = LegDocumento::query()->create(['clave' => 'terminos', 'nombre' => 'Términos y condiciones']);
    $privacidad = LegDocumento::query()->create(['clave' => 'privacidad', 'nombre' => 'Política de privacidad']);

    $versionTerminos = LegVersion::query()->create([
        'documento_id' => $terminos->id,
        'version' => '2026-1',
        'contenido' => ['titulo' => 'Términos', 'introduccion' => [], 'secciones' => []],
        'vigente_desde' => '2026-01-01',
        'publicada_en' => now(),
    ]);
    $versionPrivacidad = LegVersion::query()->create([
        'documento_id' => $privacidad->id,
        'version' => '2026-1',
        'contenido' => ['titulo' => 'Privacidad', 'introduccion' => [], 'secciones' => []],
        'vigente_desde' => '2026-01-01',
        'publicada_en' => now(),
    ]);

    $usuarioId = DB::table('sec_usuarios')->insertGetId([
        'name' => 'Cliente de prueba',
        'username' => 'cliente-prueba-'.uniqid(),
        'password' => 'x',
        'tipo_cuenta' => 'cliente',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $aceptaciones = new AceptacionesLegalesEloquent(new DocumentosLegalesPublicosEloquent);
    $aceptaciones->registrarAlCrearCuenta($usuarioId, new ConstanciaDeRegistro(
        $versionTerminos->version,
        $versionPrivacidad->version,
        TipoCuenta::Cliente,
    ));

    $filaTerminos = SecAceptacion::query()->where('usuario_id', $usuarioId)->where('documento', 'terminos')->firstOrFail();
    $filaPrivacidad = SecAceptacion::query()->where('usuario_id', $usuarioId)->where('documento', 'privacidad')->firstOrFail();

    expect($filaTerminos->version_legal_id)->toBe($versionTerminos->id);
    expect($filaPrivacidad->version_legal_id)->toBe($versionPrivacidad->id);
});
