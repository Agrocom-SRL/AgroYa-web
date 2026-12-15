<?php

use App\Dominios\Compartido\Contratos\LecturaConfiguracion;
use App\Dominios\Seguridad\Aplicacion\AccesoPorCelularActivo;
use Tests\Soporte\Esquema;

/*
 * Plantilla de autenticación de WhatsApp y interruptor del acceso por celular (ADR 0082): claves en el catálogo de
 * Integraciones con respaldo en el entorno, e interruptor apagado por defecto.
 */

const CLAVES_PLANTILLA = [
    'integraciones.whatsapp_plantilla_nombre' => 'verificacion.whatsapp.plantilla_nombre',
    'integraciones.whatsapp_plantilla_idioma' => 'verificacion.whatsapp.plantilla_idioma',
];

beforeEach(function () {
    Esquema::migrar(['create_plt_configuraciones_table']);
});

it('declara las dos claves en Integraciones, no secretas y con su respaldo', function () {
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
        'verificacion.whatsapp.plantilla_nombre' => 'codigo_de_acceso',
    ]);
    $lectura = app(LecturaConfiguracion::class);

    expect($lectura->valor('integraciones.whatsapp_plantilla_nombre'))->toBe('codigo_de_acceso')
        ->and(config('verificacion.whatsapp.plantilla_idioma'))->toBe('es');
});

it('el catálogo de WhatsApp solo trae las claves del envío por plantilla (sin la verificación inversa)', function () {
    $claves = array_values(array_filter(array_keys(config('configuracion.claves')), fn (string $clave): bool => str_starts_with($clave, 'integraciones.whatsapp_')));

    expect($claves)->toEqualCanonicalizing([
        'integraciones.whatsapp_phone_number_id',
        'integraciones.whatsapp_plantilla_nombre',
        'integraciones.whatsapp_plantilla_idioma',
        'integraciones.whatsapp_token',
    ]);
});

it('el interruptor del acceso por celular está apagado por defecto y se enciende por configuración', function () {
    expect(config('verificacion.celular.activo'))->toBeFalse()
        ->and(app(AccesoPorCelularActivo::class)->activo())->toBeFalse();

    config(['verificacion.celular.activo' => true]);

    expect(app(AccesoPorCelularActivo::class)->activo())->toBeTrue();
});
