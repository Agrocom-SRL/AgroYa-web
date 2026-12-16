<?php

use App\Dominios\Seguridad\Contratos\PropositoDeCodigo;
use App\Dominios\Seguridad\Infraestructura\Codigos\CorreoDeCodigoLocal;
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
            ->toContain((string) config('legal.sitio'))
            ->not->toContain('482 913')
            ->and(mb_strtolower($correo[$formato]))->not->toContain('whatsapp');
    }
    expect(mb_strtolower($correo['asunto']))->not->toContain('whatsapp');
})->with([
    'ingreso o registro' => [PropositoDeCodigo::VerificarTelefono, 'continuar con tu ingreso o registro'],
    'eliminación de cuenta' => [PropositoDeCodigo::EliminarCuenta, 'eliminación de tu cuenta'],
]);

it('escapa el nombre en el HTML', function () {
    $html = renderizarNotificacionDeCodigo(PropositoDeCodigo::VerificarTelefono, '<b>Eva</b>')['html'];

    expect($html)->toContain('Hola, &lt;b&gt;Eva&lt;/b&gt;.')->not->toContain('<b>Eva</b>');
});

it('el correo de desarrollo usa la misma plantilla, con el teléfono en el asunto', function () {
    $correo = new CorreoDeCodigoLocal('+59171234567', '482913', 'sms', PropositoDeCodigo::VerificarTelefono, 10);

    $html = $correo->render();
    $texto = view('correos.codigo-texto', $correo->content()->with)->render();

    expect($correo->envelope()->subject)->toBe('482913 es tu código de AgroYa (+59171234567)')
        ->and($correo->content()->text)->toBe('correos.codigo-texto')
        ->and($html)->toContain('>482913</p>')
        ->toContain('Hola.')
        ->toContain('Vence en 10 minutos')
        ->toContain('reemplaza el envío por SMS al +59171234567')
        ->and(trim($texto))->toStartWith('482913 es tu código de AgroYa.')
        ->and(mb_strtolower($html.$texto))->not->toContain('whatsapp');
});
