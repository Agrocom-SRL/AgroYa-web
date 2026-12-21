<?php

use App\Dominios\Soporte\Dominio\CategoriaTicket;
use App\Dominios\Soporte\Infraestructura\Http\Requests\CrearTicketRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(fn () => app()->setLocale('es'));

function sopValidarCategoria(string $categoria): Illuminate\Contracts\Validation\Validator
{
    return Validator::make(
        ['categoria' => $categoria, 'asunto' => 'Una duda', 'detalle' => 'Quiero saber cómo funciona esto.'],
        (new CrearTicketRequest)->rules(),
    );
}

test('un ticket nuevo admite consulta, problema técnico, queja y sugerencia', function (string $categoria) {
    expect(sopValidarCategoria($categoria)->errors()->has('categoria'))->toBeFalse();
})->with(['consulta', 'problema_tecnico', 'queja', 'sugerencia']);

test('un ticket nuevo con categoría reclamo se rechaza y orienta a «Reportar un problema» del trabajo', function () {
    $errores = sopValidarCategoria('reclamo')->errors()->get('categoria');

    expect($errores)->toBe([__('soporte.errores.categoria_reclamo')])
        ->and($errores[0])->toContain('Reportar un problema');
});

test('reclamo ya no es categoría vigente, pero se sigue leyendo en los tickets guardados', function () {
    expect(CategoriaTicket::vigentes())->not->toContain(CategoriaTicket::Reclamo)
        ->and(CategoriaTicket::from('reclamo'))->toBe(CategoriaTicket::Reclamo)
        ->and(CategoriaTicket::Reclamo->admiteTicketsNuevos())->toBeFalse()
        ->and(CategoriaTicket::Consulta->admiteTicketsNuevos())->toBeTrue()
        ->and(__('soporte.categoria.reclamo'))->toBe('Reclamo');
});
