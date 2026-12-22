<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;

/*
 * `x-atoms.select` es común a todo el panel: tiene que pintar opciones planas (valor => etiqueta),
 * agrupadas (grupo => [valor => etiqueta]) y ninguna, sin romper la página que lo usa.
 */

beforeEach(function () {
    app()->setLocale('es');
    view()->share('errors', new ViewErrorBag);
});

it('pinta opciones planas y marca la elegida', function () {
    $html = Blade::render(
        '<x-atoms.select name="cliente_id" label="Cliente" :options="$opciones" :value="2" />',
        ['opciones' => [1 => 'Julio Vaca', 2 => 'Ana Rojas']],
    );

    expect($html)->toContain('Julio Vaca')->toContain('Ana Rojas')->not->toContain('<optgroup');
    expect($html)->toMatch('/<option value="2"[^>]*selected/');
});

it('pinta opciones agrupadas con un optgroup por grupo', function () {
    $html = Blade::render(
        '<x-atoms.select name="cultivo" label="Cultivo" :options="$opciones" value="Soya" />',
        ['opciones' => ['Cultivos' => ['Soya' => 'Soya', 'Maíz' => 'Maíz'], 'Otros (pasto, potreros)' => ['Brachiaria' => 'Brachiaria']]],
    );

    expect($html)->toContain('<optgroup label="Cultivos">')->toContain('<optgroup label="Otros (pasto, potreros)">');
    expect($html)->toMatch('/<option value="Soya"[^>]*selected/');
});

it('no se rompe sin opciones', function () {
    $html = Blade::render('<x-atoms.select name="provincia_codigo" label="Provincia" :options="[]" />');

    expect($html)->toContain('name="provincia_codigo"')->not->toContain('<optgroup');
});

it('la sección de formulario muestra el contador tal cual lo recibe, sin convertir un número en «campos»', function () {
    $html = Blade::render('<x-molecules.form-section title="Historial" :count="(string) 3">x</x-molecules.form-section>');

    expect($html)->toContain('>3<')->not->toContain('campos');
});
