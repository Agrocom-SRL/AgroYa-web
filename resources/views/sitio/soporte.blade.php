{{--
    Page: soporte (GET /soporte, sitio.soporte). Pública: es la «Support URL»
    de App Store y el contacto de la ficha de Google Play. Atajos por tema,
    preguntas frecuentes agrupadas y, al costado, los canales de contacto de
    Sistema › Datos de la empresa (lo vacío no se muestra), el aviso de
    seguridad y los enlaces legales.

    Datos (`App\Dominios\Legal\Infraestructura\Http\Controllers\Web\DocumentoPublicoController::soporte`):
    - $empresa (view composer).
    - $version (documento `soporte`): `titulo`, `introduccion[0]` y dos secciones de posición fija —
      secciones[0] = contacto («Escríbenos»), secciones[1] = seguridad («Cuida tu cuenta») — cada una con
      `titulo` y `parrafos`.
    - $versionPreguntas (documento `preguntas_frecuentes`): `titulo` y una sección por grupo de preguntas
      (`titulo`, `parrafos[0]` = descripción del grupo, `preguntas: [{pregunta, respuesta, enlace?}]`). `enlace`,
      si viene, es el texto del enlace a `/eliminar-cuenta` (hoy solo lo trae la pregunta de «¿Cómo elimino mi
      cuenta?»).

    El índice de atajos y los `id` de ancla de cada grupo se derivan de su posición (no se guarda un `id` propio
    en el contenido versionado).
--}}
@php
    $contenidoSoporte = $version->contenido;
    $contenidoPreguntas = $versionPreguntas->contenido;
    $titular = (string) config('legal.titular');
    $sinHuecos = fn (string $texto): string => strtr($texto, [':titular' => $titular]);

    $grupos = $contenidoPreguntas['secciones'] ?? [];
    $contactoSeccion = $contenidoSoporte['secciones'][0] ?? ['titulo' => '', 'parrafos' => []];
    $seguridadSeccion = $contenidoSoporte['secciones'][1] ?? ['titulo' => '', 'parrafos' => []];
    $hayCanales = collect(['correo', 'telefono', 'direccion', 'ciudad'])->contains(fn (string $campo): bool => filled($empresa[$campo] ?? null));
@endphp
<x-templates.sitio-layout
    :titulo="__('sitio.soporte.titulo_pestana').' · '.__('ui.logo.alt')"
    :descripcion="__('sitio.soporte.descripcion')"
    :empresa="$empresa"
>
    <section class="s-pagina-cabecera">
        <div class="s-contenedor">
            <h1 class="s-pagina__titulo">{{ $contenidoSoporte['titulo'] ?? '' }}</h1>
            <p class="s-pagina__intro">{{ $sinHuecos($contenidoSoporte['introduccion'][0] ?? '') }}</p>

            <p><a href="#escribir">{{ __('soporte.web.ir_al_formulario') }} ↓</a></p>

            <nav class="s-atajos" aria-label="{{ __('sitio.soporte.atajos_aria') }}">
                @foreach ($grupos as $indice => $grupo)
                    <a class="s-atajo" href="#grupo-{{ $indice }}">
                        <span class="s-atajo__numero">{{ str_pad((string) ($indice + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <span class="s-atajo__titulo">{{ $grupo['titulo'] }}</span>
                        <span class="s-atajo__texto">{{ $grupo['parrafos'][0] ?? '' }}</span>
                        <span class="s-atajo__cantidad">{{ __('sitio.soporte.ver_preguntas', ['cantidad' => count($grupo['preguntas'] ?? [])]) }} →</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </section>

    <div class="s-contenedor">
        @include('sitio._formulario-soporte')
    </div>

    <div class="s-contenedor s-soporte">
        <div class="s-soporte__preguntas">
            <h2 class="s-soporte__titulo">{{ $contenidoPreguntas['titulo'] ?? '' }}</h2>

            @foreach ($grupos as $indice => $grupo)
                <section class="s-soporte__grupo" id="grupo-{{ $indice }}" aria-labelledby="grupo-{{ $indice }}-titulo">
                    <h3 id="grupo-{{ $indice }}-titulo">{{ $grupo['titulo'] }}</h3>
                    <div class="s-preguntas">
                        @foreach ($grupo['preguntas'] ?? [] as $pregunta)
                            <details class="s-pregunta">
                                <summary>{{ $sinHuecos($pregunta['pregunta']) }}</summary>
                                <div class="s-pregunta__respuesta">
                                    <p>{{ $sinHuecos($pregunta['respuesta']) }}</p>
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
                <h2 id="soporte-contacto">{{ $contactoSeccion['titulo'] }}</h2>
                <p>{{ $contactoSeccion['parrafos'][0] ?? '' }}</p>
                @if ($hayCanales)
                    @include('sitio._contacto')
                @else
                    <p class="s-soporte__vacio">{{ __('sitio.soporte.sin_canales') }}</p>
                @endif
            </section>

            <section class="s-soporte__seguridad" aria-labelledby="soporte-seguridad">
                <h2 id="soporte-seguridad">{{ $seguridadSeccion['titulo'] }}</h2>
                <p>{{ $sinHuecos($seguridadSeccion['parrafos'][0] ?? '') }}</p>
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
