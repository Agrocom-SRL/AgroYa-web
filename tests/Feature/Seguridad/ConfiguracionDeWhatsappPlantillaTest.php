<?php

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Seguridad\Aplicacion\AccesoPorCelularActivo;
use Tests\Soporte\Esquema;

/*
 * Plantilla de autenticación de WhatsApp y interruptor del acceso por celular (ADR 0082): claves en el catálogo de
 * Integraciones con respaldo en el entorno, e interruptor apagado por defecto.
 */

const CLAVES_PLANTILLA = [
    'integraciones.whatsapp_waba_id' => 'verificacion.whatsapp.waba_id',
    'integraciones.whatsapp_plantilla_nombre' => 'verificacion.whatsapp.plantilla_nombre',
    'integraciones.whatsapp_plantilla_idioma' => 'verificacion.whatsapp.plantilla_idioma',
];

beforeEach(function () {
    Esquema::migrar(['create_plt_configuraciones_table']);
});

it('declara las tres claves en Integraciones, no secretas y con su respaldo', function () {
    foreach (CLAVES_PLANTILLA as $clave => $respaldo) {
        $definicion = config('configuracion.claves')[$clave];

        expect($definicion['grupo'])->toBe('integraciones')
            ->and($definicion['es_secreto'])->toBeFalse()
            ->and($definicion['respaldo'])->toBe($respaldo)
            ->and((require base_path('lang/es/configuracion.php'))['claves'][$clave] ?? '')->not->toBe('');
    }
});

it('sin fila responde el respaldo del entorno y el idioma es es por defecto', function () {
    config([
        'verificacion.whatsapp.waba_id' => '111222333',
        'verificacion.whatsapp.plantilla_nombre' => 'codigo_de_acceso',
    ]);
    $lectura = app(LecturaConfiguracion::class);

    expect($lectura->valor('integraciones.whatsapp_waba_id'))->toBe('111222333')
        ->and($lectura->valor('integraciones.whatsapp_plantilla_nombre'))->toBe('codigo_de_acceso')
        ->and(config('verificacion.whatsapp.plantilla_idioma'))->toBe('es');
});

it('el interruptor del acceso por celular está apagado por defecto y se enciende por configuración', function () {
    expect(config('verificacion.celular.activo'))->toBeFalse()
        ->and(app(AccesoPorCelularActivo::class)->activo())->toBeFalse();

    config(['verificacion.celular.activo' => true]);

    expect(app(AccesoPorCelularActivo::class)->activo())->toBeTrue();
});
