{{--
    Page: soporte (GET /soporte, sitio.soporte). Pública: es la «Support URL»
    de App Store y el contacto de la ficha de Google Play. Atajos por tema,
    preguntas frecuentes agrupadas y, al costado, los canales de contacto de
    Sistema › Datos de la empresa (lo vacío no se muestra), el aviso de
    seguridad y los enlaces legales.

    Datos: $empresa (view composer).
--}}
@php
    $titular = (string) config('legal.titular');
    $grupos = __('sitio.soporte.grupos');
    $hayCanales = collect(['correo', 'telefono', 'whatsapp', 'direccion', 'ciudad'])->contains(fn (string $campo): bool => filled($empresa[$campo] ?? null));
@endphp
<x-templates.sitio-layout
    :titulo="__('sitio.soporte.titulo_pestana').' · '.__('ui.logo.alt')"
    :descripcion="__('sitio.soporte.descripcion')"
    :empresa="$empresa"
>
    <section class="s-soporte-cabecera">
        <div class="s-contenedor">
            <h1 class="s-pagina__titulo">{{ __('sitio.soporte.titulo') }}</h1>
            <p class="s-pagina__intro">{{ __('sitio.soporte.texto', ['titular' => $titular]) }}</p>

            <nav class="s-atajos" aria-label="{{ __('sitio.soporte.atajos_aria') }}">
                @foreach ($grupos as $indice => $grupo)
                    <a class="s-atajo" href="#{{ $grupo['id'] }}">
                        <span class="s-atajo__numero">{{ str_pad((string) ($indice + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="s-atajo__titulo">{{ $grupo['titulo'] }}</span>
                        <span class="s-atajo__texto">{{ $grupo['descripcion'] }}</span>
                        <span class="s-atajo__cantidad">{{ __('sitio.soporte.ver_preguntas', ['cantidad' => count($grupo['preguntas'])]) }} →</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </section>

    <div class="s-contenedor s-soporte">
        <div class="s-soporte__preguntas">
            <h2 class="s-soporte__titulo">{{ __('sitio.soporte.preguntas_titulo') }}</h2>

            @foreach ($grupos as $grupo)
                <section class="s-soporte__grupo" id="{{ $grupo['id'] }}" aria-labelledby="grupo-{{ $grupo['id'] }}">
                    <h3 id="grupo-{{ $grupo['id'] }}">{{ $grupo['titulo'] }}</h3>
                    <div class="s-preguntas">
                        @foreach ($grupo['preguntas'] as $pregunta)
                            <details class="s-pregunta">
                                <summary>{{ $pregunta['pregunta'] }}</summary>
                                <div class="s-pregunta__respuesta">
                                    <p>{{ str_replace(':titular', $titular, $pregunta['respuesta']) }}</p>
                                    @isset($pregunta['enlace'])
                                        <p><a href="{{ route('sitio.eliminar-cuenta') }}">{{ $pregunta['enlace'] }}</a></p>
                                    @endisset
                                </div>
                            </details>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <aside class="s-soporte__lateral">
            <section class="s-tarjeta s-soporte__contacto" aria-labelledby="soporte-contacto">
                <h2 id="soporte-contacto">{{ __('sitio.soporte.contacto_titulo') }}</h2>
                <p>{{ __('sitio.soporte.contacto_texto') }}</p>
                @if ($hayCanales)
                    @include('sitio._contacto')
                @else
                    <p class="s-soporte__vacio">{{ __('sitio.soporte.sin_canales') }}</p>
                @endif
            </section>

            <section class="s-soporte__seguridad" aria-labelledby="soporte-seguridad">
                <h2 id="soporte-seguridad">{{ __('sitio.soporte.seguridad_titulo') }}</h2>
                <p>{{ __('sitio.soporte.seguridad_texto', ['titular' => $titular]) }}</p>
            </section>

            <nav class="s-soporte__enlaces" aria-labelledby="soporte-enlaces">
                <h2 id="soporte-enlaces">{{ __('sitio.soporte.enlaces_titulo') }}</h2>
                <ul>
                    <li><a href="{{ route('sitio.eliminar-cuenta') }}">{{ __('sitio.comun.pie.eliminar_cuenta') }} →</a></li>
                    <li><a href="{{ route('legal.privacidad') }}">{{ __('sitio.comun.pie.privacidad') }} →</a></li>
                    <li><a href="{{ route('legal.terminos') }}">{{ __('sitio.comun.pie.terminos') }} →</a></li>
                </ul>
            </nav>
        </aside>
    </div>
</x-templates.sitio-layout>
