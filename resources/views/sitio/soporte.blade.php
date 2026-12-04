{{--
    Page: soporte (GET /soporte, sitio.soporte). Pública: es la «Support URL»
    de App Store y el contacto de la ficha de Google Play. Canales de contacto
    de Sistema › Datos de la empresa (lo vacío no se muestra) y preguntas
    frecuentes.

    Datos: $empresa (view composer).
--}}
@php
    $titular = (string) config('legal.titular');
@endphp
<x-templates.sitio-layout
    :titulo="__('sitio.soporte.titulo_pestana').' · '.__('ui.logo.alt')"
    :descripcion="__('sitio.soporte.descripcion')"
    :empresa="$empresa"
>
    <div class="s-contenedor s-pagina">
        <div class="s-pagina__cuerpo">
            <h1 class="s-pagina__titulo">{{ __('sitio.soporte.titulo') }}</h1>
            <p class="s-pagina__intro">{{ __('sitio.soporte.texto', ['titular' => $titular]) }}</p>

            <section class="s-bloque s-tarjeta" aria-labelledby="soporte-contacto">
                <h2 id="soporte-contacto">{{ __('sitio.soporte.contacto_titulo') }}</h2>
                <p>{{ __('sitio.soporte.contacto_texto') }}</p>
                @include('sitio._contacto')
            </section>

            <section class="s-bloque" aria-labelledby="soporte-preguntas">
                <h2 id="soporte-preguntas">{{ __('sitio.soporte.preguntas_titulo') }}</h2>
                <div class="s-preguntas">
                    @foreach (__('sitio.soporte.preguntas') as $pregunta)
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
        </div>
    </div>
</x-templates.sitio-layout>
