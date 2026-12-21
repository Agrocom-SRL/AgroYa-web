<?php

use App\Dominios\Notificaciones\Aplicacion\ObtenerPreferenciasDeAvisosDeUsuario;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Implementación de LecturaPreferenciasDeAvisosDeUsuario (ADR 0096 F6): delega en PreferenciasDeAvisos, el mismo caso
 * de uso de `GET /api/preferencias/avisos` — la ficha del panel ve exactamente lo mismo que ve la cuenta, sin leer
 * `ntf_preferencias_avisos` por su cuenta ni inventar categorías propias.
 */

uses(TestCase::class);

beforeEach(function () {
    app()->setLocale('es');
    Esquema::migrar(['create_plt_bitacoras_table', 'create_ntf_preferencias_avisos_table']);
});

test('sin nada guardado, el catálogo del rol viene todo activo', function () {
    $resultado = app(ObtenerPreferenciasDeAvisosDeUsuario::class)->delUsuario(1, CategoriaDeAviso::ROL_CLIENTE);

    expect($resultado['general'])->toBeTrue()
        ->and($resultado['categorias'])->not->toBeEmpty()
        ->and(collect($resultado['categorias'])->every(fn (array $c): bool => $c['activo'] === true))->toBeTrue();
});

test('el catálogo del rol cliente no trae categorías exclusivas del operador', function () {
    $resultado = app(ObtenerPreferenciasDeAvisosDeUsuario::class)->delUsuario(1, CategoriaDeAviso::ROL_CLIENTE);

    expect(collect($resultado['categorias'])->pluck('id')->all())->not->toContain(CategoriaDeAviso::NuevasSolicitudes->value);
});

test('cada categoría trae su título y descripción ya traducidos, no una clave cruda', function () {
    $resultado = app(ObtenerPreferenciasDeAvisosDeUsuario::class)->delUsuario(1, CategoriaDeAviso::ROL_CLIENTE);

    $mensajes = collect($resultado['categorias'])->firstWhere('id', CategoriaDeAviso::Mensajes->value);

    expect($mensajes['titulo'])->not->toContain('avisos_preferencias.')
        ->and($mensajes['titulo'])->toBe(__('avisos_preferencias.categorias.mensajes.titulo'));
});
