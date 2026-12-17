<?php

use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Notificaciones\CodigoDeVerificacion;

/*
 * Diseño del correo con el código de un solo uso: el código en el asunto y en la primera línea (Gmail y Mail lo
 * detectan para copiarlo o autocompletarlo), en HTML y en texto plano, con su vigencia y sin mencionar WhatsApp.
 */

/** @return array{asunto: string, html: string, texto: string} */
function renderizarNotificacionDeCodigo(PropositoDeCodigo $proposito, string $nombre = 'Ana'): array
{
    $mensaje = (new CodigoDeVerificacion($nombre, '482913', $proposito, 15))->toMail(null);
    /** @var array{html: string, text: string} $vistas */
    $vistas = $mensaje->view;

    return [
        'asunto' => (string) $mensaje->subject,
        'html' => view($vistas['html'], $mensaje->viewData)->render(),
        'texto' => view($vistas['text'], $mensaje->viewData)->render(),
    ];
}

it('pone el código al inicio del asunto, del HTML y del texto plano', function () {
    $correo = renderizarNotificacionDeCodigo(PropositoDeCodigo::VerificarTelefono);

    expect($correo['asunto'])->toBe('482913 es tu código de AgroYa')
        ->and(trim($correo['texto']))->toStartWith('482913 es tu código de AgroYa.');

    // La primera línea visible y la vista previa de la bandeja llevan el código.
    $cuerpo = substr($correo['html'], (int) strpos($correo['html'], '<body'));
    expect(strip_tags($cuerpo))->toMatch('/^\s*482913 es tu código de AgroYa\./');
});

it('muestra el código grande, monoespaciado y seleccionable de un toque', function () {
    $html = renderizarNotificacionDeCodigo(PropositoDeCodigo::VerificarTelefono)['html'];

    expect($html)->toMatch('/<p class="ag-codigo"[^>]*user-select: all;[^>]*>482913<\/p>/')
        ->toMatch('/<p class="ag-codigo"[^>]*monospace[^>]*font-size: 40px/')
        ->toContain('Mantén presionado el código para copiarlo.')
        ->toContain('max-width: 560px')
        ->not->toContain('<script');
});

it('incluye vigencia, motivo, aviso de seguridad y pie del titular, sin WhatsApp', function (PropositoDeCodigo $proposito, string $motivo) {
    $correo = renderizarNotificacionDeCodigo($proposito);

    foreach (['html', 'texto'] as $formato) {
        expect($correo[$formato])
            ->toContain('Vence en 15 minutos y sirve una sola vez.')
            ->toContain($motivo)
            ->toContain('Hola, Ana.')
            ->toContain('Si no lo pediste, ignora este correo. Nunca compartas este código.')
            ->toContain('AgroYa es un servicio de '.config('legal.titular'))
            ->toContain(rtrim((string) config('app.url'), '/'))
            ->not->toContain('482 913')
            ->and(mb_strtolower($correo[$formato]))->not->toContain('whatsapp');
    }
    expect($correo['html'])
        ->toContain('content="light"')
        ->toContain('color-scheme: light')
        ->not->toContain('prefers-color-scheme')
        ->not->toContain('light dark');
    expect(mb_strtolower($correo['asunto']))->not->toContain('whatsapp');
})->with([
    'ingreso o registro' => [PropositoDeCodigo::VerificarTelefono, 'continuar con tu ingreso o registro'],
    'eliminación de cuenta' => [PropositoDeCodigo::EliminarCuenta, 'eliminación de tu cuenta'],
]);

it('escapa el nombre en el HTML', function () {
    $html = renderizarNotificacionDeCodigo(PropositoDeCodigo::VerificarTelefono, '<b>Eva</b>')['html'];

    expect($html)->toContain('Hola, &lt;b&gt;Eva&lt;/b&gt;.')->not->toContain('<b>Eva</b>');
});

it('lleva la marca y el estilo de las páginas públicas: logo PNG por URL absoluta y pie con los enlaces legales', function () {
    $correo = renderizarNotificacionDeCodigo(PropositoDeCodigo::VerificarTelefono);
    $logo = asset('marca/agroya-logo-horizontal-oscuro-h40@2x.png');

    expect($logo)->toStartWith('http')
        ->and($correo['html'])->toContain('<img src="'.$logo.'" width="161" height="40" alt="AgroYa"')
        ->not->toContain('.svg')
        ->toContain('Manrope')
        ->toContain(route('legal.privacidad'))
        ->toContain(route('legal.terminos'))
        ->toContain(route('sitio.soporte'))
        ->and($correo['texto'])->toContain(route('legal.privacidad'))
        ->toContain(route('legal.terminos'));
});
