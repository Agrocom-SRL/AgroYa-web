{{--
    Template: sitio-layout — la ÚNICA plantilla de las páginas públicas: inicio,
    soporte, eliminar cuenta, términos y privacidad. Documento completo y liviano:
    su propia hoja (`resources/css/sitio.css`), sin Bootstrap ni el JS del panel.
    Cabecera oscura con el logo horizontal, el menú y el cambio de tema; contenido
    y pie con los enlaces legales, iguales en todas las páginas.

    Tema claro/oscuro: es el mismo del panel y del acceso. `tema-inicial` lo aplica
    antes del primer pintado desde `localStorage['ag-theme']` y el botón
    (`resources/js/sitio/comun.js` → `molecules/theme-toggle.js`) lo cambia y lo
    guarda, así que elegirlo en cualquier página vale para todo el sistema.

    Props:
    - titulo (string): título de la pestaña, ya traducido.
    - descripcion (string): meta descripción y Open Graph, ya traducida.
    - empresa (array): datos públicos de la empresa (`DatosPublicosDeLaEmpresa::todos()`).
    - scripts (list<string>): entradas de Vite extra (p. ej. el JS del inicio).
--}}
@props([
    'titulo',
    'descripcion',
    'empresa',
    'scripts' => [],
])

@php
    $base = rtrim($empresa['url_publica'] ?? (string) config('app.url'), '/');
    $titular = (string) config('legal.titular');
    $nombreTitular = $empresa['razon_social'] ?? $titular;
    $inicio = route('sitio.inicio');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titulo }}</title>
    <meta name="description" content="{{ $descripcion }}">
    <link rel="canonical" href="{{ $base.request()->getPathInfo() }}">
    <script>document.documentElement.classList.add('js')</script>
    <x-atoms.tema-inicial />

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <meta name="theme-color" content="{{ config('marca.color_tema') }}">

    <meta property="og:type" content="website">
    <meta property="og:locale" content="es_BO">
    <meta property="og:site_name" content="{{ __('ui.logo.alt') }}">
    <meta property="og:title" content="{{ $titulo }}">
    <meta property="og:description" content="{{ $descripcion }}">
    <meta property="og:url" content="{{ $base.request()->getPathInfo() }}">
    <meta property="og:image" content="{{ $base }}/og-image-1200x630.png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $titulo }}">
    <meta name="twitter:description" content="{{ $descripcion }}">
    <meta name="twitter:image" content="{{ $base }}/og-image-1200x630.png">

    {{ $head ?? '' }}

    @vite(array_merge(['resources/css/sitio.css', 'resources/js/sitio/comun.js'], $scripts))
</head>
<body>
    <a class="s-saltar" href="#contenido">{{ __('sitio.comun.saltar') }}</a>

    <header class="s-cabecera">
        <div class="s-contenedor s-cabecera__fila">
            <a class="s-cabecera__marca" href="{{ $inicio }}" aria-label="{{ __('sitio.comun.inicio_aria_label') }}">
                <img
                    src="{{ asset('marca/agroya-logo-horizontal-oscuro-h32.png') }}"
                    srcset="{{ asset('marca/agroya-logo-horizontal-oscuro-h32@2x.png') }} 2x, {{ asset('marca/agroya-logo-horizontal-oscuro-h32@3x.png') }} 3x"
                    width="129" height="32" alt="{{ __('ui.logo.alt') }}"
                >
            </a>

            <nav class="s-cabecera__nav" aria-label="{{ __('sitio.comun.menu_aria_label') }}">
                <a href="{{ $inicio }}#como-funciona">{{ __('sitio.comun.nav.como_funciona') }}</a>
                <a href="{{ $inicio }}#apps">{{ __('sitio.comun.nav.operadores') }}</a>
                <a href="{{ $inicio }}#confianza">{{ __('sitio.comun.nav.confianza') }}</a>
                <a href="{{ route('sitio.soporte') }}" @if (request()->routeIs('sitio.soporte')) aria-current="page" @endif>{{ __('sitio.comun.nav.soporte') }}</a>
            </nav>

            {{-- El mismo acceso al panel del pie, fuera del menú para que se vea también en móvil. --}}
            <a class="s-cabecera__acceso" href="{{ route('login.form') }}">{{ __('sitio.comun.pie.acceso_equipo') }}</a>

            {{-- Mismo `data-ag-theme-toggle` que el panel; íconos en SVG porque el sitio no carga la fuente de íconos del panel. --}}
            <button type="button" class="s-tema" data-ag-theme-toggle aria-label="{{ __('ui.theme.toggle') }}">
                <svg class="s-tema__icono s-tema__icono--a-oscuro" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3a9 9 0 1 0 9 9c0-.46-.04-.92-.1-1.36a5.39 5.39 0 0 1-4.4 2.26 5.4 5.4 0 0 1-3.14-9.8c-.44-.06-.9-.1-1.36-.1Z"/></svg>
                <svg class="s-tema__icono s-tema__icono--a-claro" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 7a5 5 0 1 0 0 10 5 5 0 0 0 0-10ZM2 13h2a1 1 0 0 0 0-2H2a1 1 0 0 0 0 2Zm18 0h2a1 1 0 0 0 0-2h-2a1 1 0 0 0 0 2ZM11 2v2a1 1 0 0 0 2 0V2a1 1 0 0 0-2 0Zm0 18v2a1 1 0 0 0 2 0v-2a1 1 0 0 0-2 0ZM5.99 4.58a1 1 0 0 0-1.41 1.41l1.06 1.06a1 1 0 0 0 1.41-1.41L5.99 4.58Zm12.37 12.37a1 1 0 0 0-1.41 1.41l1.06 1.06a1 1 0 0 0 1.41-1.41l-1.06-1.06Zm1.06-10.96a1 1 0 0 0-1.41-1.41l-1.06 1.06a1 1 0 0 0 1.41 1.41l1.06-1.06ZM7.05 18.36a1 1 0 0 0-1.41-1.41l-1.06 1.06a1 1 0 0 0 1.41 1.41l1.06-1.06Z"/></svg>
            </button>
        </div>
    </header>

    <main id="contenido">
        {{ $slot }}
    </main>

    <footer class="s-pie">
        <div class="s-contenedor">
            <div class="s-pie__grilla">
                <div>
                    <a class="s-pie__marca" href="{{ $inicio }}" aria-label="{{ __('sitio.comun.inicio_aria_label') }}">
                        <img
                            src="{{ asset('marca/agroya-logo-horizontal-oscuro-h40.png') }}"
                            srcset="{{ asset('marca/agroya-logo-horizontal-oscuro-h40@2x.png') }} 2x"
                            width="161" height="40" alt="{{ __('ui.logo.alt') }}" loading="lazy"
                        >
                    </a>
                    <p class="s-pie__descripcion">{{ __('sitio.comun.pie.descripcion', ['titular' => $titular]) }}</p>
                    <p class="s-pie__empresa">
                        <span>{{ __('sitio.comun.pie.sistema_de') }}</span>
                        {{-- El logo es rectangular: va centrado en una placa cuadrada clara (`.s-pie__agrocom`). --}}
                        <span class="s-pie__agrocom">
                            <img
                                src="{{ asset('img/marca/agrocom-logo.png') }}"
                                srcset="{{ asset('img/marca/agrocom-logo@2x.png') }} 2x"
                                width="71" height="48" alt="{{ __('sitio.comun.pie.agrocom_alt') }}" loading="lazy"
                            >
                        </span>
                    </p>
                </div>

                <nav aria-label="{{ __('sitio.comun.menu_aria_label') }}">
                    <h2>{{ __('sitio.comun.pie.producto') }}</h2>
                    <ul>
                        <li><a href="{{ $inicio }}#como-funciona">{{ __('sitio.comun.nav.como_funciona') }}</a></li>
                        <li><a href="{{ $inicio }}#apps">{{ __('sitio.comun.nav.operadores') }}</a></li>
                        <li><a href="{{ $inicio }}#confianza">{{ __('sitio.comun.nav.confianza') }}</a></li>
                        <li><a href="{{ $inicio }}#descarga">{{ __('sitio.comun.nav.descargar') }}</a></li>
                    </ul>
                </nav>

                <nav aria-label="{{ __('sitio.comun.pie.aria_label') }}">
                    <h2>{{ __('sitio.comun.pie.legal') }}</h2>
                    <ul>
                        <li><a href="{{ route('legal.privacidad') }}">{{ __('sitio.comun.pie.privacidad') }}</a></li>
                        <li><a href="{{ route('legal.terminos') }}">{{ __('sitio.comun.pie.terminos') }}</a></li>
                        <li><a href="{{ route('sitio.soporte') }}">{{ __('sitio.comun.pie.soporte') }}</a></li>
                        <li><a href="{{ route('sitio.eliminar-cuenta') }}">{{ __('sitio.comun.pie.eliminar_cuenta') }}</a></li>
                        <li><a class="s-pie__acceso" href="{{ route('login.form') }}">{{ __('sitio.comun.pie.acceso_equipo') }}</a></li>
                    </ul>
                </nav>
            </div>

            <div class="s-pie__legal">
                <span>{{ preg_replace('/(?<!\.)\.\.(?!\.)/', '.', __('sitio.comun.pie.derechos', ['year' => date('Y'), 'titular' => $nombreTitular])) }}</span>
                @if ($empresa['nit'] || $empresa['ciudad'])
                    <span>{{ collect([$empresa['nit'] ? __('sitio.comun.pie.nit', ['nit' => $empresa['nit']]) : null, $empresa['ciudad']])->filter()->implode(' · ') }}</span>
                @endif
            </div>
        </div>
    </footer>
</body>
</html>
