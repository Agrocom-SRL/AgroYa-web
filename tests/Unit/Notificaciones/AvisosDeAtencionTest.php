<?php

use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatRevisado;
use App\Dominios\Notificaciones\Aplicacion\ArmarPush;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReclamoRespondido;
use App\Dominios\Notificaciones\Aplicacion\Reglas\ReglaReporteDelChatRevisado;
use App\Dominios\Notificaciones\Dominio\CanalPush;
use App\Dominios\Notificaciones\Dominio\CategoriaDeAviso;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoRespondido;
use App\Dominios\Seguridad\Contratos\CanalesDeAvisoDeCuenta;
use App\Dominios\Solicitudes\Contratos\LecturaContextoSolicitudes;
use Tests\TestCase;

uses(TestCase::class);

test('el mensaje de soporte en un reclamo avisa a las partes a las que va, con la solicitud y el reclamo', function () {
    $armada = (new ReglaReclamoRespondido)->armar(new ReclamoRespondido(reclamoId: 7, solicitudId: 31, mensajeId: 90, usuariosDestinatarios: [900, 700, 710]));

    expect($armada->tipo)->toBe(TipoNotificacion::ReclamoRespondido)
        ->and($armada->tipo->value)->toBe('reclamo_respondido')
        ->and($armada->claveEvento)->toBe('reclamo_respondido:7:90')
        ->and($armada->recurso)->toBe(RecursoNotificable::Solicitud)
        ->and($armada->recursoId)->toBe(31)
        ->and($armada->parametros)->toBe(['solicitud' => 31, 'reclamo' => 7, 'dato_reclamo_id' => 7])
        ->and($armada->destinatarios)->toEqual([Destinatario::usuario(900), Destinatario::usuario(700), Destinatario::usuario(710)]);
});

test('cada respuesta de soporte en el mismo reclamo es otro aviso', function () {
    $regla = new ReglaReclamoRespondido;

    expect($regla->armar(new ReclamoRespondido(7, 31, 90, [900]))->claveEvento)
        ->not->toBe($regla->armar(new ReclamoRespondido(7, 31, 91, [900]))->claveEvento);
});

test('el reporte del chat revisado avisa solo a quien reportó y no lleva la resolución ni la sanción', function () {
    $armada = (new ReglaReporteDelChatRevisado)->armar(new ReporteDelChatRevisado(reporteId: 4, solicitudId: 31, reportanteUsuarioId: 900));

    expect($armada->tipo)->toBe(TipoNotificacion::ReporteRevisado)
        ->and($armada->tipo->value)->toBe('reporte_revisado')
        ->and($armada->recurso)->toBe(RecursoNotificable::Solicitud)
        ->and($armada->recursoId)->toBe(31)
        ->and($armada->destinatarios)->toEqual([Destinatario::usuario(900)])
        ->and(array_keys($armada->parametros))->toBe(['solicitud', 'reporte'])
        ->and(__('notificaciones.titulo.reporte_revisado', $armada->parametros))->toBe('Revisamos tu reporte. Gracias por avisarnos.');

    $evento = new ReflectionClass(ReporteDelChatRevisado::class);
    $propiedades = array_map(static fn (ReflectionProperty $p): string => $p->getName(), $evento->getProperties());

    expect($propiedades)->toBe(['reporteId', 'solicitudId', 'reportanteUsuarioId']);
});

test('los avisos de reclamo y de reporte revisado salen por push en el canal cuenta', function (TipoNotificacion $tipo, CategoriaDeAviso $categoria) {
    expect(CanalPush::deTipo($tipo))->toBe(CanalPush::Cuenta)
        ->and(CategoriaDeAviso::deTipo($tipo))->toBe($categoria)
        ->and(CategoriaDeAviso::saleComoPush($tipo))->toBeTrue();
})->with([
    'reclamo abierto' => [TipoNotificacion::ReclamoAbierto, CategoriaDeAviso::Cuenta],
    'reclamo resuelto' => [TipoNotificacion::ReclamoResuelto, CategoriaDeAviso::Cuenta],
    'reclamo apelado' => [TipoNotificacion::ReclamoApelado, CategoriaDeAviso::Cuenta],
    'reclamo respondido' => [TipoNotificacion::ReclamoRespondido, CategoriaDeAviso::Soporte],
    'reporte revisado' => [TipoNotificacion::ReporteRevisado, CategoriaDeAviso::Soporte],
]);

test('el push de la respuesta en un reclamo lleva a la solicitud con el id del reclamo, y el del reporte revisado no dice la resolución', function () {
    $solicitudes = new class implements LecturaContextoSolicitudes
    {
        public function porIds(array $ids): array
        {
            return [];
        }

        public function conteoPorEstado(): array
        {
            return [];
        }
    };
    $canales = new class implements CanalesDeAvisoDeCuenta
    {
        public function canales(int $usuarioId): array
        {
            return ['sonido' => true, 'vibracion' => true];
        }
    };
    $armar = new ArmarPush($solicitudes, $canales);

    $reclamo = $armar->para((new ReglaReclamoRespondido)->armar(new ReclamoRespondido(7, 31, 90, [900])), 55, 900);
    $reporte = $armar->para((new ReglaReporteDelChatRevisado)->armar(new ReporteDelChatRevisado(4, 31, 900)), 56, 900);

    expect($reclamo?->datos)->toMatchArray(['tipo' => 'reclamo_respondido', 'recurso_tipo' => 'solicitud', 'recurso_id' => '31', 'reclamo_id' => '7', 'canal' => 'cuenta', 'categoria' => 'soporte'])
        ->and($reporte?->datos)->toMatchArray(['tipo' => 'reporte_revisado', 'recurso_tipo' => 'solicitud', 'recurso_id' => '31', 'canal' => 'cuenta'])
        ->and($reporte?->cuerpo)->toBe('Gracias por avisarnos.')
        ->and(implode(' ', [$reporte?->titulo, $reporte?->cuerpo, ...array_values($reporte?->datos ?? [])]))->not->toContain('advertencia', 'sancion', 'sanción', 'ocult');
});
