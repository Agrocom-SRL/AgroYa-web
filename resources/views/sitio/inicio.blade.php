{{--
    Page: inicio del sitio público (GET /, sitio.inicio), para quien no tiene
    sesión en el panel. Portada con la escena 3D (dron sobre un campo al
    amanecer) y el relato de cómo funciona ligado al scroll; después las dos
    apps, la confianza, la descarga y el contacto.

    La escena (`resources/js/sitio/inicio.js`) se carga después del primer
    render; mientras tanto, y siempre con «reducir movimiento», sin WebGL o con
    datos ahorrados, se ve la foto de respaldo.

    Datos: $empresa (view composer, `DatosPublicosDeLaEmpresa`).
--}}
@php
    $pasos = __('sitio.inicio.relato.pasos');
    $roles = ['cliente' => ['foto' => 'cliente', 'alto' => 532], 'operador' => ['foto' => 'operador', 'alto' => 640]];
    $pilares = [
        ['ilustracion' => 'vacio_documentos'],
        ['ilustracion' => 'vacio_calificaciones'],
        ['ilustracion' => 'vacio_mis_ofertas'],
    ];
    $apps = [
        'cliente' => ['nombre' => __('sitio.inicio.roles.cliente.nombre'), 'para' => __('sitio.inicio.descarga.cliente')],
        'operador' => ['nombre' => __('sitio.inicio.roles.operador.nombre'), 'para' => __('sitio.inicio.descarga.operador')],
    ];
    // El dron de Blender solo se pide si el archivo existe; si no, la escena dibuja el procedimental.
    $modelo = config('sitio.modelo_dron');
    $modelo = $modelo && is_file(public_path($modelo)) ? $modelo : null;
    // El campo de Blender (terreno + soya) se pide solo si están los tres archivos.
    $campo = config('sitio.modelo_campo', []);
    $campo = $campo && collect($campo)->every(fn ($ruta) => $ruta && is_file(public_path($ruta))) ? $campo : null;
    // Los archivos de `modelos/` no llevan hash en el nombre: la fecha del archivo en la URL permite cachearlos un mes.
    $versionado = fn (string $ruta) => asset($ruta).'?v='.filemtime(public_path($ruta));
@endphp
<x-templates.sitio-layout
    :titulo="__('sitio.inicio.titulo_pestana')"
    :descripcion="__('sitio.inicio.descripcion')"
    :empresa="$empresa"
    :scripts="['resources/js/sitio/inicio.js']"
    :navegacion="true"
>
    <x-slot:head>
        <link rel="preload" as="image" type="image/avif"
            imagesrcset="{{ asset('images/sitio/escena-vertical-480.avif') }} 480w, {{ asset('images/sitio/escena-vertical-720.avif') }} 720w"
            imagesizes="100vw" media="(max-width: 767px)" fetchpriority="high">
        <link rel="preload" as="image" type="image/avif"
            imagesrcset="{{ asset('images/sitio/escena-768.avif') }} 768w, {{ asset('images/sitio/escena-1200.avif') }} 1200w"
            imagesizes="100vw" media="(min-width: 768px)" fetchpriority="high">
    </x-slot:head>

    <section class="s-relato" id="como-funciona" data-ag-relato aria-label="{{ __('sitio.inicio.relato.aria_label') }}">
        <div class="s-relato__escena">
            <div class="ag-escena" data-ag-escena @if ($modelo) data-ag-escena-modelo="{{ $versionado($modelo) }}" @endif @if ($campo) data-ag-escena-terreno="{{ $versionado($campo['terreno']) }}" data-ag-escena-soya="{{ $versionado($campo['soya']) }}" data-ag-escena-soya-estres="{{ $versionado($campo['soya_estres']) }}" @endif>
                <picture class="ag-escena__respaldo">
                    <source media="(max-width: 767px)" type="image/avif" srcset="{{ asset('images/sitio/escena-vertical-480.avif') }} 480w, {{ asset('images/sitio/escena-vertical-720.avif') }} 720w" sizes="100vw">
                    <source media="(max-width: 767px)" type="image/webp" srcset="{{ asset('images/sitio/escena-vertical-480.webp') }} 480w, {{ asset('images/sitio/escena-vertical-720.webp') }} 720w" sizes="100vw">
                    <source type="image/avif" srcset="{{ asset('images/sitio/escena-768.avif') }} 768w, {{ asset('images/sitio/escena-1200.avif') }} 1200w" sizes="100vw">
                    <source type="image/webp" srcset="{{ asset('images/sitio/escena-768.webp') }} 768w, {{ asset('images/sitio/escena-1200.webp') }} 1200w" sizes="100vw">
                    <img src="{{ asset('images/sitio/escena-1200.jpg') }}" width="1200" height="762" alt="{{ __('sitio.inicio.hero.escena_alt') }}" fetchpriority="high" decoding="async">
                </picture>
            </div>
            <div class="s-relato__velo" aria-hidden="true"></div>
        </div>

        <div class="s-relato__contenido">
            <div class="s-contenedor s-portada" data-ag-capitulo>
                <p class="s-portada__etiqueta">{{ __('sitio.inicio.hero.etiqueta') }}</p>
                <h1 class="s-portada__titulo">{{ __('sitio.inicio.hero.titulo') }}</h1>
                <p class="s-portada__texto">{{ __('sitio.inicio.hero.texto') }}</p>
                <div class="s-portada__acciones">
                    <a class="s-boton s-boton--primario" href="#descarga">{{ __('sitio.inicio.hero.cta') }}</a>
                    <a class="s-boton s-boton--fantasma" href="#apps">{{ __('sitio.inicio.hero.cta_secundario') }}</a>
                </div>
                <p class="s-portada__desplazar">{{ __('sitio.inicio.hero.desplazar') }}</p>
            </div>

            <ol class="s-capitulos s-contenedor">
                @foreach ($pasos as $paso)
                    <li class="s-capitulo" data-ag-capitulo>
                        <article class="s-capitulo__tarjeta">
                            <p class="s-capitulo__numero">{{ $paso['numero'] }}</p>
                            <h2 class="s-capitulo__titulo">{{ $paso['titulo'] }}</h2>
                            <p class="s-capitulo__texto">{{ $paso['texto'] }}</p>
                            <p class="s-capitulo__dato">{{ $paso['dato'] }}</p>
                        </article>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="s-seccion" id="apps" aria-labelledby="apps-titulo">
        <div class="s-contenedor">
            <div class="s-seccion__cabeza" data-ag-revelar>
                <h2 class="s-seccion__titulo" id="apps-titulo">{{ __('sitio.inicio.roles.titulo') }}</h2>
                <p class="s-seccion__texto">{{ __('sitio.inicio.roles.texto') }}</p>
            </div>

            <div class="s-roles">
                @foreach ($roles as $rol => $datos)
                    <article class="s-rol" data-ag-revelar>
                        <div class="s-rol__foto">
                            @include('sitio._imagen', ['nombre' => $datos['foto'], 'anchos' => [560, 960], 'ancho' => 960, 'alto' => $datos['alto'], 'tamanos' => '(min-width: 860px) 36rem, 100vw', 'alt' => ''])
                        </div>
                        <div class="s-rol__cuerpo">
                            <span class="s-distintivo">{{ __("sitio.inicio.roles.{$rol}.distintivo") }}</span>
                            <h3 class="s-rol__nombre">{{ __("sitio.inicio.roles.{$rol}.nombre") }}</h3>
                            <p class="s-rol__para">{{ __("sitio.inicio.roles.{$rol}.para") }}</p>
                            <ul class="s-lista-check">
                                @foreach (__("sitio.inicio.roles.{$rol}.items") as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="s-seccion s-confianza" id="confianza" aria-labelledby="confianza-titulo">
        <div class="s-contenedor">
            <div class="s-seccion__cabeza" data-ag-revelar>
                <h2 class="s-seccion__titulo" id="confianza-titulo">{{ __('sitio.inicio.confianza.titulo') }}</h2>
                <p class="s-seccion__texto">{{ __('sitio.inicio.confianza.texto') }}</p>
            </div>

            <div class="s-confianza__grilla">
                @foreach (__('sitio.inicio.confianza.items') as $indice => $pilar)
                    <article class="s-pilar" data-ag-revelar>
                        <img class="s-pilar__ilustracion" src="{{ asset('ilustraciones/'.$pilares[$indice]['ilustracion'].'.svg') }}" width="208" height="156" alt="" loading="lazy" decoding="async">
                        <h3 class="s-pilar__titulo">{{ $pilar['titulo'] }}</h3>
                        <p class="s-pilar__texto">{{ $pilar['texto'] }}</p>
                    </article>
                @endforeach
            </div>

            <div class="s-calculo" data-ag-revelar>
                <div>
                    <h3 class="s-calculo__titulo">{{ __('sitio.inicio.confianza.calculo.titulo') }}</h3>
                    <p class="s-calculo__nota">{{ __('sitio.inicio.confianza.calculo.nota') }}</p>
                </div>
                <p class="s-calculo__formula">
                    <span>{{ __('sitio.inicio.confianza.calculo.hectareas') }}</span>
                    <span aria-label="{{ __('sitio.inicio.confianza.calculo.por') }}">×</span>
                    <span>{{ __('sitio.inicio.confianza.calculo.precio') }}</span>
                    <span aria-label="{{ __('sitio.inicio.confianza.calculo.igual') }}">=</span>
                    <strong class="s-calculo__total">{{ __('sitio.inicio.confianza.calculo.total') }}</strong>
                </p>
            </div>

            <p class="s-confianza__privacidad">{{ __('sitio.inicio.confianza.privacidad') }}</p>
        </div>
    </section>

    <section class="s-seccion" id="descarga" aria-labelledby="descarga-titulo">
        <div class="s-contenedor">
            <div class="s-seccion__cabeza" data-ag-revelar>
                <h2 class="s-seccion__titulo" id="descarga-titulo">{{ __('sitio.inicio.descarga.titulo') }}</h2>
                <p class="s-seccion__texto">{{ __('sitio.inicio.descarga.texto') }}</p>
            </div>

            <div class="s-apps">
                @foreach ($apps as $app => $datos)
                    <article class="s-app" data-ag-revelar>
                        <div class="s-app__cabeza">
                            <img class="s-app__icono" src="{{ asset('img/apps/agroya-icono-'.$app.'.svg') }}" width="80" height="80" alt="" loading="lazy">
                            <div>
                                <h3 class="s-app__nombre">{{ $datos['nombre'] }}</h3>
                                <p class="s-app__para">{{ $datos['para'] }}</p>
                            </div>
                        </div>
                        <div class="s-tiendas">
                            @include('sitio._tienda', ['nombreApp' => $datos['nombre'], 'tienda' => 'google_play', 'url' => $empresa['tiendas'][$app]['google_play']])
                            @include('sitio._tienda', ['nombreApp' => $datos['nombre'], 'tienda' => 'app_store', 'url' => $empresa['tiendas'][$app]['app_store']])
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="s-seccion s-seccion--sin-arriba" id="contacto" aria-labelledby="contacto-titulo">
        <div class="s-contenedor s-contacto">
            <div class="s-contacto__foto" data-ag-revelar>
                @include('sitio._imagen', ['nombre' => 'preparacion', 'anchos' => [480, 800], 'ancho' => 800, 'alto' => 533, 'tamanos' => '(min-width: 860px) 38rem, 100vw', 'alt' => ''])
            </div>
            <div data-ag-revelar>
                <h2 class="s-seccion__titulo" id="contacto-titulo">{{ __('sitio.inicio.contacto.titulo') }}</h2>
                <p class="s-seccion__texto">{{ __('sitio.inicio.contacto.texto') }}</p>
                @include('sitio._contacto')
                <a class="s-enlace-flecha" href="{{ route('sitio.soporte') }}">{{ __('sitio.inicio.contacto.enlace_soporte') }} →</a>
            </div>
        </div>
    </section>
</x-templates.sitio-layout>
