<?php

use Illuminate\Support\Facades\Route;

/*
 * Humo de las páginas legales públicas (docs/politicas/legal.md): términos y
 * privacidad existen, responden sin sesión, muestran la versión y la vigencia
 * de `config/legal.php`, no llevan aviso de borrador ni marcas pendientes, y
 * omiten sin marcas los datos de contacto que no están configurados. No toca
 * la base de datos.
 */

beforeEach(function () {
    $this->withoutVite();

    // El idioma del panel sale de `APP_LOCALE=es` del `.env`; la prueba no
    // depende de ese archivo (CI no lo tiene y caería en el idioma por
    // defecto del framework, sin textos).
    app()->setLocale('es');
    app()->setFallbackLocale('es');
});

dataset('documentos legales', [
    'términos' => ['terminos', '/terminos', 'legal.terminos'],
    'privacidad' => ['privacidad', '/privacidad', 'legal.privacidad'],
]);

it('responde sin sesión y muestra título, versión y vigencia', function (string $documento, string $ruta) {
    $respuesta = $this->get($ruta);

    $respuesta->assertOk();
    $respuesta->assertSee(__("legal.{$documento}.titulo"));
    $respuesta->assertSee(__('legal.comun.version', ['version' => config("legal.documentos.{$documento}.version")]));
    $respuesta->assertSee('data-ag-legal-version', false);
})->with('documentos legales');

it('tiene nombre de ruta y no pide autenticación', function (string $documento, string $ruta, string $nombre) {
    $laRuta = Route::getRoutes()->getByName($nombre);

    expect($laRuta)->not->toBeNull()
        ->and($laRuta->uri())->toBe(ltrim($ruta, '/'));

    $autenticacion = collect($laRuta->gatherMiddleware())
        ->filter(fn ($middleware) => is_string($middleware) && (str_starts_with($middleware, 'auth') || str_contains($middleware, 'Authenticate')));

    expect($autenticacion)->toBeEmpty();
})->with('documentos legales');

it('no muestra aviso de borrador ni marcas de pendiente', function (string $documento, string $ruta) {
    $this->get($ruta)
        ->assertOk()
        ->assertDontSee('BORRADOR')
        ->assertDontSee('POR DEFINIR')
        ->assertDontSee('data-ag-legal-borrador', false);

    expect(file_get_contents(base_path('lang/es/legal.php')))
        ->not->toContain('[POR DEFINIR]')
        ->not->toContain('borrador_titulo');
})->with('documentos legales');

it('trae la versión vigente de cada documento', function (string $documento, string $version, string $desde) {
    expect(config("legal.documentos.{$documento}.version"))->toBe($version)
        ->and(config("legal.documentos.{$documento}.vigente_desde"))->toBe($desde);
})->with([
    'términos' => ['terminos', '2026-18', '2026-12-29'],
    'privacidad' => ['privacidad', '2026-16', '2026-12-29'],
]);

it('nombra el producto y el titular y no deja marcadores sin resolver', function (string $documento, string $ruta) {
    $this->get($ruta)
        ->assertOk()
        ->assertSee('AgroYa')
        ->assertSee('Ciudad Comercio, pasillo J, oficina 229')
        ->assertDontSee(':producto')
        ->assertDontSee(':titular')
        ->assertDontSee(':meses')
        ->assertDontSee(':dias_sin_antecedentes')
        ->assertDontSee(':gracia')
        ->assertDontSee(':plazo')
        ->assertDontSee(':respaldos')
        ->assertDontSee(':servicio_meses')
        ->assertDontSee(':emergencia_dias')
        ->assertDontSee(':valor');
})->with('documentos legales');

it('omite sin marcas los datos de contacto que no están configurados', function (string $documento, string $ruta) {
    config([
        'legal.contacto' => ['correo' => null, 'telefono' => null],
        'legal.redes' => ['facebook' => null, 'instagram' => null, 'tiktok' => null, 'youtube' => null],
        'legal.empresa' => ['razon_social' => null, 'nit' => null, 'representante' => null, 'jurisdiccion' => null],
    ]);

    $this->get($ruta)
        ->assertOk()
        ->assertSee('data-ag-legal-contacto', false)
        ->assertDontSee('Correo electrónico')
        ->assertDontSee('NIT')
        ->assertDontSee('Redes sociales oficiales')
        ->assertDontSee('tribunales de');
})->with('documentos legales');

it('muestra los datos de contacto cuando están configurados', function (string $documento, string $ruta) {
    config([
        'legal.contacto' => ['correo' => 'soporte@ejemplo.test', 'telefono' => '+591 70000000'],
        'legal.redes' => ['facebook' => 'agroya.bo', 'instagram' => null, 'tiktok' => null, 'youtube' => null],
        'legal.empresa' => ['razon_social' => 'Agrocom Ejemplo S.R.L.', 'nit' => '123456', 'representante' => null, 'jurisdiccion' => 'Santa Cruz de la Sierra'],
    ]);

    $this->get($ruta)
        ->assertOk()
        ->assertSee('soporte@ejemplo.test')
        ->assertSee('+591 70000000')
        ->assertSee('Agrocom Ejemplo S.R.L.')
        ->assertSee('123456')
        ->assertSee('Facebook (agroya.bo)')
        ->assertDontSee('<strong>WhatsApp', false);
})->with('documentos legales');

it('los términos dicen que el uso es sin costo por ahora y que los precios se avisarán', function () {
    $this->get('/terminos')
        ->assertOk()
        ->assertSee('Por ahora, usar AgroYa no tiene costo')
        ->assertSee('Aceptas estos términos y la política de privacidad una sola vez')
        ->assertSee('Cada trabajo se rige por la versión que estaba publicada el día en que se adjudicó')
        ->assertSee('los publicará en una versión nueva de estos términos antes de que empiecen a aplicarse');
});

it('la política da los plazos de eliminación y conservación del código', function () {
    $this->get('/privacidad')
        ->assertOk()
        ->assertSee('Tienes 7 días para arrepentirte')
        ->assertSee('rotan cada 30 días')
        ->assertSee('solo un hash con una clave del servidor')
        ->assertSee('se borran 12 meses después de que el trabajo se cierra')
        ->assertDontSee('36 meses')
        ->assertSee('Guardamos la versión de los términos y de la política de privacidad que aceptaste, la fecha y la app que usaste, mientras exista tu cuenta')
        ->assertDontSee('Hoy no guardamos qué versión')
        ->assertSee('los operadores registrados, incluso los que siguen en revisión')
        ->assertDontSee('operadores habilitados')
        ->assertSee('donde declaras los colindantes sensibles')
        ->assertSee('se borran a los 14 días')
        ->assertSee('ticket de soporte sin cerrar sobre ese trabajo')
        ->assertDontSee('sin plazo de borrado automático. Si eliminas')
        ->assertDontSee('y tu fecha de nacimiento se anonimizan')
        ->assertSee('No pedimos tu fecha de nacimiento')
        ->assertSee('Soy mayor de 18 años');
});

it('la política describe la ubicación y los proveedores que usan las apps', function () {
    $this->get('/privacidad')
        ->assertOk()
        ->assertSee('La ubicación de tu teléfono no se envía a Agrocom')
        ->assertSee('nunca le llega')
        ->assertSee('Google Maps')
        ->assertSee('Firebase Cloud Messaging')
        ->assertDontSee('ingreso con huella o rostro')
        ->assertDontSee('OpenStreetMap')
        ->assertDontSee('última posición')
        ->assertDontSee('botón de auxilio o reportas');
});

it('los términos no prometen seguimiento del operador ni botón de auxilio, y describen la rescisión', function () {
    $this->get('/terminos')
        ->assertOk()
        ->assertSee('no sigue ni muestra la ubicación del operador')
        ->assertSee('no tiene un botón de auxilio')
        ->assertSee('rescindir')
        ->assertDontSee('última ubicación de la app del operador')
        ->assertDontSee('avisa a soporte con la ubicación')
        ->assertSee('El operador puede subir fotos del avance del trabajo para que el cliente las vea')
        ->assertSee('La app no mide el avance en el lote')
        ->assertSee('puede hacerlo un administrador de Agrocom')
        ->assertDontSee('no recibe fotos de avance')
        ->assertDontSee('no impone penalidades')
        ->assertDontSee('la pantalla para aceptar la nueva versión');
});

it('cada documento enlaza al otro y el pie del login enlaza a los dos', function () {
    $this->get('/terminos')->assertSee(route('legal.privacidad'), false);
    $this->get('/privacidad')->assertSee(route('legal.terminos'), false);

    $this->get('/login')
        ->assertOk()
        ->assertSee(route('legal.terminos'), false)
        ->assertSee(route('legal.privacidad'), false);
});

it('los términos dicen cómo se ordenan las ofertas, sin cupo de conversaciones ni fecha de nacimiento', function () {
    $this->get('/terminos')
        ->assertOk()
        ->assertSee('tiene en cuenta la calificación del operador y otros criterios del servicio')
        ->assertDontSee('muestra primero las ofertas de los operadores')
        ->assertSee('menor precio, por mejor calificación o por más reciente')
        ->assertSee('no pedimos tu fecha de nacimiento')
        ->assertDontSee('hasta tres operadores')
        ->assertDontSee('tienen prioridad');
});

it('la política dice qué se guarda de las fotos del avance, quién las ve y cuándo se borran', function () {
    $this->get('/privacidad')
        ->assertOk()
        ->assertSee('sin la ubicación donde se tomó')
        ->assertSee('Las fotos del avance las ve además, en el panel, el personal autorizado de Agrocom')
        ->assertSee('las fotos de su avance y el texto de sus reclamos se borran 12 meses')
        ->assertSee('las fotos del avance que subiste')
        ->assertSee('en cada solicitud, el cultivo, el detalle de las hectáreas si lo escribes, los obstáculos del terreno');

    $this->get('/eliminar-cuenta')
        ->assertOk()
        ->assertSee('Fotos del avance del trabajo')
        ->assertSee('espera a que el operador lo marque como terminado')
        ->assertDontSee('finalízalo si eres el cliente');
});

it('la política nombra solo al correo como canal del código, las preferencias de notificaciones y el proceso manual de derechos', function () {
    $this->get('/privacidad')
        ->assertOk()
        ->assertSee('Un proveedor de correo (SMTP)')
        ->assertSee('tu celular como dato de contacto (sin verificar)')
        ->assertDontSee('Firebase Authentication')
        ->assertDontSee('SMS')
        ->assertSee('la oficina puede llamarte o escribirte por WhatsApp, un servicio de Meta')
        ->assertSee('siempre por correo')
        ->assertSee('mostrar sobre otras apps')
        ->assertSee('preferencias de notificaciones')
        ->assertSee('la pides y la oficina la prepara a mano')
        ->assertSee('en un plazo máximo de 30 días')
        ->assertDontSee('tu fecha de nacimiento, si no tienes otra cuenta');
});

it('WhatsApp y Meta solo aparecen en la frase del formulario web', function () {
    $pagina = (string) $this->get('/privacidad')->assertOk()->getContent();

    expect(substr_count($pagina, 'WhatsApp'))->toBe(1)
        ->and(preg_match_all('/\bMeta\b/', $pagina))->toBe(1);
});

it('los términos, soporte y eliminación de cuenta dicen que el código llega solo por correo', function (string $ruta) {
    $this->get($ruta)
        ->assertOk()
        ->assertDontSee('SMS')
        ->assertDontSee('Firebase Authentication')
        ->assertDontSee('WhatsApp');
})->with(['/terminos', '/soporte', '/eliminar-cuenta', '/']);

it('los términos no prometen pedir de nuevo la aceptación ni guardar su constancia', function () {
    $this->get('/terminos')
        ->assertOk()
        ->assertSee('No te avisaremos en la app ni te pediremos aceptarla de nuevo')
        ->assertDontSee('la app te pedirá aceptarla')
        ->assertDontSee('como prueba de tu aceptación')
        ->assertSee('salvo mientras haya un reclamo abierto')
        ->assertSee('en las observaciones de la solicitud')
        ->assertSee('y las del avance del trabajo no deben mostrar personas identificables');

    $this->get('/eliminar-cuenta')->assertOk()->assertDontSee('36 meses');
});
