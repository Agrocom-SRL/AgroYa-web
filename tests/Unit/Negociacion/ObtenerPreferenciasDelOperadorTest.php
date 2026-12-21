<?php

use App\Dominios\Negociacion\Aplicacion\ObtenerPreferenciasDelOperador;
use App\Dominios\Negociacion\Aplicacion\PreferenciasDeAviso;
use Tests\Soporte\Esquema;
use Tests\TestCase;

/*
 * Implementación de LecturaPreferenciasDelOperador (ADR 0096 F6): delega en PreferenciasDeAviso, el mismo caso de uso
 * de `GET /api/preferencias` — la ficha del panel no vuelve a leer `neg_preferencias` por su cuenta.
 */

uses(TestCase::class);

beforeEach(function () {
    Esquema::migrar(['create_plt_bitacoras_table', 'create_neg_preferencias_table']);
});

test('sin nada guardado, activo y sin hectáreas mínimas', function () {
    $resultado = app(ObtenerPreferenciasDelOperador::class)->delUsuario(1);

    expect($resultado['nuevas_solicitudes'])->toBeTrue()
        ->and($resultado['hectareas_minimas'])->toBeNull();
});

test('lo que guarda PreferenciasDeAviso es lo que lee la ficha: hectáreas mínimas aparte, apagado si se apaga', function () {
    app(PreferenciasDeAviso::class)->guardar(5, ['nuevas_solicitudes' => ['activo' => false, 'hectareas_minimas' => '12.5000']]);

    $resultado = app(ObtenerPreferenciasDelOperador::class)->delUsuario(5);

    expect($resultado['nuevas_solicitudes'])->toBeFalse()
        ->and($resultado['hectareas_minimas'])->toBe('12.5000')
        ->and($resultado['filtros'])->not->toHaveKey('hectareas_minimas')
        ->and($resultado['filtros'])->not->toHaveKey('activo');
});
