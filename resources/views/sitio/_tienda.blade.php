{{--
    Botón de una tienda para una app. Sin enlace configurado (Sistema › Datos de
    la empresa o `config/sitio.php`), queda deshabilitado con «Muy pronto».

    Datos: $nombreApp (string), $tienda ('google_play'|'app_store'), $url (?string).
--}}
@php
    $nombreTienda = __("sitio.comun.tiendas.{$tienda}");
    $pre = $url ? __("sitio.comun.tiendas.{$tienda}_pre") : __('sitio.comun.tiendas.pronto');
@endphp
<a
    class="s-tienda"
    @if ($url)
        href="{{ $url }}" rel="noopener"
        aria-label="{{ __('sitio.comun.tiendas.aria', ['app' => $nombreApp, 'tienda' => $nombreTienda]) }}"
    @else
        aria-disabled="true" role="link"
        aria-label="{{ __('sitio.comun.tiendas.aria_pronto', ['app' => $nombreApp, 'tienda' => $nombreTienda]) }}"
    @endif
>
    @if ($tienda === 'google_play')
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.6 1.8c-.3.3-.4.7-.4 1.2v18c0 .5.1.9.4 1.2l10-10.2L3.6 1.8zm11.3 9-2.8-2.8L4.9 1.1l9.9 5.7 2.9 1.7-2.8 2.3zm0 2.4 2.8 2.3-2.9 1.7-9.9 5.7 7.2-6.9 2.8-2.8zm6.2-2.2-2.6-1.5-3.1 2.5 3.1 2.5 2.6-1.5c.9-.5.9-1.5 0-2z"/></svg>
    @else
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16.4 12.6c0-2.6 2.1-3.8 2.2-3.9-1.2-1.8-3.1-2-3.7-2-1.6-.2-3.1.9-3.9.9-.8 0-2-.9-3.4-.9-1.7 0-3.3 1-4.2 2.6-1.8 3.1-.5 7.7 1.3 10.2.9 1.2 1.9 2.6 3.2 2.6 1.3-.1 1.8-.8 3.3-.8 1.6 0 2 .8 3.4.8 1.4 0 2.3-1.3 3.1-2.5 1-1.4 1.4-2.8 1.4-2.9-.1 0-2.7-1-2.7-4.1zM13.9 5c.7-.9 1.2-2 1.1-3.2-1 0-2.3.7-3 1.6-.7.8-1.2 2-1.1 3.1 1.1.1 2.3-.6 3-1.5z"/></svg>
    @endif
    <span>
        <small>{{ $pre }}</small>
        <strong>{{ $nombreTienda }}</strong>
    </span>
</a>
