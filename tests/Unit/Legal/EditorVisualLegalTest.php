<?php

use App\Dominios\Legal\Infraestructura\Http\FormularioLegal;
use App\Dominios\Legal\Infraestructura\Http\ReemplazosLegales;
use Database\Seeders\Catalogo\LegalDocumentosSeeder;
use Illuminate\Foundation\Testing\Concerns\InteractsWithViews;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class, InteractsWithViews::class);

/** Los campos tal como vuelven del navegador: saltos CRLF y extremos recortados. */
function enviadoPorElNavegador(array $formulario): array
{
    array_walk_recursive($formulario, function (&$valor): void {
        $valor = trim(str_replace("\n", "\r\n", (string) $valor));
    });

    return $formulario;
}

it('abre y guarda cada documento real dejándolo idéntico byte a byte', function () {
    Lang::setLocale('es');
    $contenidos = (new ReflectionMethod(LegalDocumentosSeeder::class, 'contenidos'))->invoke(new LegalDocumentosSeeder);

    expect($contenidos)->toHaveCount(5);

    foreach ($contenidos as $clave => $contenido) {
        $nuevo = FormularioLegal::aContenido(enviadoPorElNavegador(FormularioLegal::aFormulario($contenido)));
        $guardado = FormularioLegal::conservarOrden($nuevo, $contenido);

        $esperado = $contenido;
        if (($esperado['titulo_pestana'] ?? '') === '') {
            unset($esperado['titulo_pestana']);
        }

        expect(json_encode($guardado))->toBe(json_encode($esperado), $clave);
    }
});

it('conserva el orden nuevo de las secciones, los marcadores y los condicionales', function () {
    $anterior = ['titulo' => 'T', 'introduccion' => [], 'secciones' => [
        ['titulo' => 'A', 'parrafos' => [':producto y :titular']],
        ['titulo' => 'B', 'condicionales' => [['si' => 'correo', 'texto' => 'Escribe a :valor.']]],
    ]];
    $formulario = FormularioLegal::aFormulario($anterior);
    $formulario['secciones'] = array_reverse($formulario['secciones']);

    $guardado = FormularioLegal::conservarOrden(FormularioLegal::aContenido($formulario), $anterior);

    expect($guardado['secciones'])->toBe(array_reverse($anterior['secciones']));
});

it('el HTML pegado queda como texto y la página pública lo escapa', function () {
    $contenido = FormularioLegal::aContenido(['titulo' => 'T', 'introduccion' => '<b onclick="x()">hola</b>']);

    expect($contenido['introduccion'])->toBe(['<b onclick="x()">hola</b>']);
    expect(e($contenido['introduccion'][0]))->not->toContain('<b');
});

it('da un valor a cada marcador del editor', function () {
    expect(ReemplazosLegales::de([]))->toHaveKeys([':producto', ':titular', ':sitio', ':direccion', ':meses']);
});

it('la vista previa y las versiones exigen sesión del panel', function () {
    foreach (['panel.organizacion.legal.vista-previa', 'panel.organizacion.legal.versiones.show'] as $nombre) {
        expect(Route::getRoutes()->getByName($nombre)?->gatherMiddleware())->toContain('auth:interno');
    }
});

it('la vista previa exige permiso de edición y no se indexa', function () {
    $codigo = file_get_contents(app_path('Dominios/Legal/Infraestructura/Http/Controllers/Web/LegalController.php'));

    expect($codigo)->toContain('public function vistaPrevia(')
        ->toContain('tienePermiso($request, self::PERMISO_EDITAR), 403)')
        ->toContain("'X-Robots-Tag' => 'noindex, nofollow'");
});

it('solo «Legal» queda activo en el menú, no también «Organización»', function () {
    $menu = [['label' => 'menu.sistema.titulo', 'icono' => 'tune', 'ruta' => null, 'hijos' => [
        ['label' => 'menu.sistema.items.organizacion', 'icono' => 'apartment', 'ruta' => 'panel.organizacion.index'],
        ['label' => 'menu.sistema.items.legal', 'icono' => 'gavel', 'ruta' => 'panel.organizacion.legal.index'],
    ]]];

    Route::get('/prueba-menu', fn () => '')->name('panel.organizacion.legal.prueba');
    Route::getRoutes()->refreshNameLookups();
    $this->get('/prueba-menu');

    $html = (string) $this->blade('<x-templates.panel-layout :menu="$menu" user-name="A">x</x-templates.panel-layout>', ['menu' => $menu]);

    preg_match_all('/<a[^>]*ag-menu-item[^>]*is-active[^>]*>/s', $html, $activos);
    expect($activos[0])->not->toBeEmpty();
    foreach ($activos[0] as $enlace) {
        expect($enlace)->toContain(route('panel.organizacion.legal.index'));
    }
});
