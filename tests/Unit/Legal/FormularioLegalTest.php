<?php

use App\Dominios\Legal\Infraestructura\Http\FormularioLegal;
use Database\Seeders\Catalogo\LegalDocumentosSeeder;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/*
 * El editor por secciones del panel convierte el contenido de un documento legal en campos de
 * texto y de vuelta. Guardar sin tocar nada no puede cambiar el documento: ni perder los
 * condicionales, los párrafos finales o las preguntas, ni reordenar secciones.
 */

uses(TestCase::class);

/** @return array<string, array<string, mixed>> */
function contenidosSembrados(): array
{
    Lang::setLocale('es');
    $metodo = new ReflectionMethod(LegalDocumentosSeeder::class, 'contenidos');

    return $metodo->invoke(new LegalDocumentosSeeder);
}

/** Igualdad del contenido sin depender del orden de las claves de cada sección. */
function normalizado(array $contenido): array
{
    $contenido['secciones'] = array_map(function (array $s): array {
        ksort($s);

        return $s;
    }, $contenido['secciones'] ?? []);
    $contenido['introduccion'] ??= [];
    if (($contenido['titulo_pestana'] ?? null) === null) {
        unset($contenido['titulo_pestana']);
    }
    ksort($contenido);

    return $contenido;
}

it('guardar sin cambios devuelve exactamente cada documento sembrado', function () {
    $documentos = contenidosSembrados();
    expect($documentos)->not->toBeEmpty();

    foreach ($documentos as $clave => $contenido) {
        $formulario = FormularioLegal::aFormulario($contenido);

        expect(FormularioLegal::errores($formulario))->toBe([], $clave);
        expect(normalizado(FormularioLegal::aContenido($formulario)))->toEqual(normalizado($contenido), $clave);
    }
});

it('arma párrafos, ítems y preguntas desde el texto del editor', function () {
    $contenido = FormularioLegal::aContenido([
        'titulo' => ' Título ',
        'titulo_pestana' => '',
        'introduccion' => "Uno\nsigue\n\n\nDos",
        'secciones' => [
            'n2' => ['titulo' => 'B', 'items' => "a\n\n b \n", 'preguntas' => "¿P?\nR.\n\n¿Q?\nS\nmás."],
            '0' => ['titulo' => 'A', 'parrafos' => '', 'condicionales' => '[{"si":"redes","texto":"En :valor."}]'],
        ],
    ]);

    expect($contenido)->toBe([
        'titulo' => 'Título',
        'introduccion' => ['Uno sigue', 'Dos'],
        'secciones' => [
            ['titulo' => 'B', 'items' => ['a', 'b'], 'preguntas' => [
                ['pregunta' => '¿P?', 'respuesta' => 'R.'],
                ['pregunta' => '¿Q?', 'respuesta' => 'S más.'],
            ]],
            ['titulo' => 'A', 'condicionales' => [['si' => 'redes', 'texto' => 'En :valor.']]],
        ],
    ]);
});

it('rechaza una pregunta sin respuesta y condicionales que no son la lista esperada', function () {
    $errores = FormularioLegal::errores(['secciones' => [
        3 => ['titulo' => 'X', 'preguntas' => "¿Sola?\n\n¿Con?\nSí."],
        7 => ['titulo' => 'Y', 'condicionales' => '{"si":"redes"}'],
    ]]);

    expect($errores)->toBe([
        'secciones.3.preguntas' => 'legal.panel.editor.error_pregunta_sin_respuesta',
        'secciones.7.condicionales' => 'legal.panel.editor.error_condicionales',
    ]);
});
