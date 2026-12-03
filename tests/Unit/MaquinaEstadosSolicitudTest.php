<?php

use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Dominio\TransicionesSolicitud;

/*
 * Máquina de estados de la solicitud de servicio (`negociacion-contrato.md` §1, invariante 7
 * de CLAUDE.md). Pura, sin Eloquent ni base: la tabla COMPLETA de transiciones permitidas y
 * prohibidas, y las propiedades de cada estado.
 */

/** @return array<string, list<string>> */
function transicionesEsperadas(): array
{
    return [
        'borrador' => ['abierta', 'cancelada'],
        'abierta' => ['con_ofertas', 'adjudicada', 'cancelada'],
        'con_ofertas' => ['abierta', 'adjudicada', 'cancelada'],
        'adjudicada' => ['en_ejecucion', 'abierta', 'cancelada', 'finalizada'],
        'en_ejecucion' => ['finalizada', 'cancelada'],
        'finalizada' => ['calificada', 'en_reclamo'],
        'calificada' => ['en_reclamo'],
        'en_reclamo' => ['finalizada', 'calificada', 'cancelada'],
        'cancelada' => [],
    ];
}

test('la tabla de transiciones permite exactamente lo que dice la especificación y nada más', function () {
    $esperadas = transicionesEsperadas();

    foreach (EstadoSolicitud::cases() as $desde) {
        foreach (EstadoSolicitud::cases() as $hacia) {
            expect(TransicionesSolicitud::permitida($desde, $hacia))
                ->toBe(in_array($hacia->value, $esperadas[$desde->value], true), "{$desde->value} -> {$hacia->value}");
        }
    }
});

test('el camino feliz recorre el ciclo de punta a punta', function () {
    $camino = [
        EstadoSolicitud::Borrador, EstadoSolicitud::Abierta, EstadoSolicitud::ConOfertas, EstadoSolicitud::Adjudicada,
        EstadoSolicitud::EnEjecucion, EstadoSolicitud::Finalizada, EstadoSolicitud::Calificada,
    ];

    foreach (array_slice($camino, 0, -1) as $indice => $desde) {
        expect(TransicionesSolicitud::permitida($desde, $camino[$indice + 1]))->toBeTrue();
    }
});

test('calificada y cancelada son terminales para la lista de activas', function () {
    foreach ([EstadoSolicitud::Calificada, EstadoSolicitud::Cancelada] as $terminal) {
        expect($terminal->esTerminal())->toBeTrue();
    }

    expect(TransicionesSolicitud::destinosDesde(EstadoSolicitud::Cancelada))->toBe([])
        ->and(EstadoSolicitud::EnEjecucion->esTerminal())->toBeFalse();
});

test('desde en_ejecucion solo se finaliza o se rescinde, y la cancelación común no la admite', function () {
    expect(TransicionesSolicitud::permitida(EstadoSolicitud::EnEjecucion, EstadoSolicitud::Cancelada))->toBeTrue()
        ->and(EstadoSolicitud::EnEjecucion->admiteCancelacion())->toBeFalse()
        ->and(EstadoSolicitud::EnEjecucion->admiteRescision())->toBeTrue()
        ->and(EstadoSolicitud::Adjudicada->admiteRescision())->toBeTrue()
        ->and(EstadoSolicitud::Abierta->admiteRescision())->toBeFalse()
        ->and(TransicionesSolicitud::destinosDesde(EstadoSolicitud::EnEjecucion))->toBe([EstadoSolicitud::Finalizada, EstadoSolicitud::Cancelada])
        ->and(TransicionesSolicitud::permitida(EstadoSolicitud::Finalizada, EstadoSolicitud::EnReclamo))->toBeTrue();
});

test('ningún estado vuelve a borrador y nadie se transiciona a sí mismo', function () {
    foreach (EstadoSolicitud::cases() as $estado) {
        expect(TransicionesSolicitud::permitida($estado, EstadoSolicitud::Borrador))->toBeFalse()
            ->and(TransicionesSolicitud::permitida($estado, $estado))->toBeFalse();
    }
});

test('solo los estados con equipo fijado llegan a la app de campo', function () {
    expect(EstadoSolicitud::conEquipo())->toBe([EstadoSolicitud::Adjudicada, EstadoSolicitud::EnEjecucion])
        ->and(EstadoSolicitud::Abierta->tieneEquipo())->toBeFalse()
        ->and(EstadoSolicitud::EnEjecucion->tieneEquipo())->toBeTrue();
});

test('solo abierta y con_ofertas están en el mercado de los operadores', function () {
    $enMercado = array_filter(EstadoSolicitud::cases(), fn (EstadoSolicitud $e) => $e->enMercado());

    expect(array_map(fn (EstadoSolicitud $e) => $e->value, array_values($enMercado)))->toBe(['abierta', 'con_ofertas']);
});

test('el cliente cancela mientras la solicitud no esté en ejecución', function () {
    $cancelables = array_filter(EstadoSolicitud::cases(), fn (EstadoSolicitud $e) => $e->admiteCancelacion());

    expect(array_map(fn (EstadoSolicitud $e) => $e->value, array_values($cancelables)))->toBe([
        'borrador', 'abierta', 'con_ofertas', 'adjudicada', 'en_reclamo',
    ]);
});

test('toda transición apunta a un estado que existe y cada estado tiene fila en la tabla', function () {
    $esperadas = transicionesEsperadas();

    expect(array_keys($esperadas))->toEqualCanonicalizing(array_map(fn (EstadoSolicitud $e) => $e->value, EstadoSolicitud::cases()));
});

test('la solicitud no expira: no existe el estado expirada y ninguna transición del mercado lleva a un estado que cierre sola', function () {
    expect(EstadoSolicitud::tryFrom('expirada'))->toBeNull();

    foreach ([EstadoSolicitud::Abierta, EstadoSolicitud::ConOfertas] as $enMercado) {
        expect(array_map(fn (EstadoSolicitud $e) => $e->value, TransicionesSolicitud::destinosDesde($enMercado)))
            ->not->toContain('expirada')
            ->and(TransicionesSolicitud::permitida($enMercado, EstadoSolicitud::Cancelada))->toBeTrue();
    }
});
