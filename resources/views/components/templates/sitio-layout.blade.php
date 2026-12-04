{{--
    Template: sitio-layout (sitio web público: inicio, soporte, eliminar cuenta)
    Documento completo y liviano: su propia hoja (`resources/css/sitio.css`), sin
    Bootstrap ni el JS del panel. Cabecera oscura con el logo horizontal en su
    variante para fondo oscuro, contenido y pie con los enlaces legales.

    Props:
    - titulo (string): título de la pestaña, ya traducido.
    - descripcion (string): meta descripción y Open Graph, ya traducida.
    - empresa (array): datos públicos de la empresa (`DatosPublicosDeLaEmpresa::todos()`).
    - scripts (list<string>): entradas de Vite extra (p. ej. el JS del inicio).
    - navegacion (bool): muestra los enlaces a las secciones del inicio.
--}}
@props([
    'titulo',
    'descripcion',
    'empresa',
    'scripts' => [],
    'navegacion' => false,
])

@php
    $base = rtrim($empresa['url_publica'] ?? (string) config('app.url'), '/');
    $titular = (string) config('legal.titular');
    $nombreTitular = $empresa['razon_social'] ?? $titular;
    $inicio = route('sitio.inicio');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titulo }}</title>
    <meta name="description" content="{{ $descripcion }}">
    <link rel="canonical" href="{{ $base.request()->getPathInfo() }}">
    <script>document.documentElement.classList.add('js')</script>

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

    @vite(array_merge(['resources/css/sitio.css'], $scripts))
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

            @if ($navegacion)
                <nav class="s-cabecera__nav" aria-label="{{ __('sitio.comun.menu_aria_label') }}">
                    <a href="{{ $inicio }}#como-funciona">{{ __('sitio.comun.nav.como_funciona') }}</a>
                    <a href="{{ $inicio }}#apps">{{ __('sitio.comun.nav.operadores') }}</a>
                    <a href="{{ $inicio }}#confianza">{{ __('sitio.comun.nav.confianza') }}</a>
                    <a href="{{ route('sitio.soporte') }}">{{ __('sitio.comun.nav.soporte') }}</a>
                </nav>
            @endif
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
                        <img
                            src="{{ asset('img/marca/agrocom-logo.png') }}"
                            srcset="{{ asset('img/marca/agrocom-logo@2x.png') }} 2x"
                            width="71" height="48" alt="{{ __('sitio.comun.pie.agrocom_alt') }}" loading="lazy"
                        >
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
                <span>{{ __('sitio.comun.pie.derechos', ['year' => date('Y'), 'titular' => $nombreTitular]) }}</span>
                @if ($empresa['nit'] || $empresa['ciudad'])
                    <span>{{ collect([$empresa['nit'] ? __('sitio.comun.pie.nit', ['nit' => $empresa['nit']]) : null, $empresa['ciudad']])->filter()->implode(' · ') }}</span>
                @endif
                <span>{{ __('sitio.comun.pie.atribucion') }}</span>
            </div>
        </div>
    </footer>
</body>
</html>
