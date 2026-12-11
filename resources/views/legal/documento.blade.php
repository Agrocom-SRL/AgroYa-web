{{--
    Page: documento legal público (GET /terminos → legal.terminos,
    GET /privacidad → legal.privacidad). Sin sesión: lo enlazan las fichas de
    las tiendas y las apps (docs/politicas/legal.md). Usa la plantilla única del
    sitio público (`templates/sitio-layout`): misma cabecera, pie y tema que el
    inicio, soporte y eliminar cuenta.

    Datos:
    - $documento ('terminos' | 'privacidad'): qué documento se muestra. Su texto
      vive en `lang/es/legal.php`; su versión y su vigencia, en `config/legal.php`.

    Los marcadores del texto (`:producto`, `:titular`, `:meses`…) se reemplazan
    con `config/legal.php`. Razón social, NIT, domicilio, ciudad, sitio y canales
    de contacto salen de `$empresa` (Sistema › Datos de la empresa, con los valores
    de entorno de respaldo; view composer de `DatosPublicosDeLaEmpresa`). Cada sección puede traer `condicionales`: líneas que
    solo salen si el dato de contacto está configurado. La última sección,
    «Contacto y datos del titular», se arma con lo que esté configurado y omite
    lo nulo. El texto se escapa siempre: no hay HTML crudo.
--}}
@php
    $otro = $documento === 'terminos' ? 'privacidad' : 'terminos';
    $config = config("legal.documentos.{$documento}");
    $vigencia = \Illuminate\Support\Carbon::parse($config['vigente_desde'])
        ->locale(app()->getLocale())
        ->translatedFormat('j \d\e F \d\e Y');

    $producto = (string) config('legal.producto');
    $reemplazos = [
        ':producto' => $producto,
        ':titular' => (string) config('legal.titular'),
        ':sitio_empresa' => (string) config('legal.sitio_empresa'),
        ':sitio' => (string) ($empresa['url_publica'] ?? config('legal.sitio')),
        ':direccion' => (string) ($empresa['direccion'] ?? ''),
        ':meses' => (string) config('legal.conservacion_verificacion_meses'),
        ':dias_sin_antecedentes' => (string) config('legal.conservacion_verificacion_dias_sin_antecedentes'),
        ':gracia' => (string) config('legal.eliminacion_gracia_dias'),
        ':plazo' => (string) config('legal.eliminacion_plazo_dias'),
        ':respaldos' => (string) config('legal.respaldos_dias'),
        ':servicio_meses' => (string) config('legal.conservacion_servicio_meses'),
        ':emergencia_dias' => (string) config('legal.conservacion_emergencia_dias'),
    ];

    // Datos opcionales: solo cuenta lo que tenga valor.
    $presente = fn ($valor) => is_string($valor) && trim($valor) !== '';
    $redes = collect(config('legal.redes', []))
        ->filter($presente)
        ->map(fn ($cuenta, $red) => __("legal.comun.redes.{$red}").' ('.trim($cuenta).')')
        ->values();
    $valores = array_filter([
        'jurisdiccion' => $empresa['jurisdiccion'] ?? config('legal.empresa.jurisdiccion'),
        'correo' => $empresa['correo'],
        'telefono' => $empresa['telefono'],
        'whatsapp' => $empresa['whatsapp'],
        'redes' => $redes->isNotEmpty() ? $redes->implode(', ') : null,
    ], $presente);

    // Sin dirección se omite la cláusula «, con domicilio en :direccion»; y si un
    // dato termina en punto (S.R.L.) no se duplica al cerrar la frase.
    $sinHuecos = function (string $texto) use ($reemplazos): string {
        if (($reemplazos[':direccion'] ?? '') === '') {
            $texto = preg_replace('/,?\s*con domicilio en :direccion/u', '', $texto);
        }

        return preg_replace('/(?<!\.)\.\.(?!\.)/', '.', strtr($texto, $reemplazos));
    };

    $secciones = __("legal.{$documento}.secciones");

    // Sección final de contacto: etiqueta => valor, sin nulos.
    $contacto = array_filter([
        'titular' => config('legal.titular'),
        'razon_social' => $empresa['razon_social'],
        'nit' => $empresa['nit'],
        'representante' => config('legal.empresa.representante'),
        'direccion' => $empresa['direccion'],
        'ciudad' => $empresa['ciudad'],
        'correo' => $empresa['correo'],
        'telefono' => $empresa['telefono'],
        'whatsapp' => $empresa['whatsapp'],
        'sitio' => $empresa['url_publica'],
        'sitio_empresa' => config('legal.sitio_empresa'),
        'redes' => $valores['redes'] ?? null,
    ], $presente);
    $numeroContacto = count($secciones) + 1;
    $tituloPestana = __("legal.{$documento}.titulo_pestana").' · '.$producto;
    $descripcion = __("legal.{$documento}.titulo").' · '.$producto;
@endphp
<x-templates.sitio-layout
    :titulo="$tituloPestana"
    :descripcion="$descripcion"
    :empresa="$empresa"
>
    <section class="s-pagina-cabecera">
        <div class="s-contenedor">
            <div class="s-pagina__cuerpo">
                <h1 class="s-pagina__titulo">{{ __("legal.{$documento}.titulo") }}</h1>
                <p class="s-pagina-cabecera__meta" data-ag-legal-version>
                    <span>{{ __('legal.comun.version', ['version' => $config['version']]) }}</span>
                    <span aria-hidden="true">·</span>
                    <span>{{ __('legal.comun.vigente_desde', ['fecha' => $vigencia]) }}</span>
                </p>
            </div>
        </div>
    </section>

    <div class="s-contenedor s-pagina">
        <article class="s-documento">
            @foreach (__("legal.{$documento}.introduccion") as $parrafo)
                <p class="s-pagina__intro">{{ $sinHuecos($parrafo) }}</p>
            @endforeach

            <nav class="s-tarjeta s-documento__indice s-bloque" aria-label="{{ __('legal.comun.indice_aria_label') }}">
                <h2>{{ __('legal.comun.indice') }}</h2>
                <ol>
                    @foreach ($secciones as $indice => $seccion)
                        <li><a href="#seccion-{{ $indice + 1 }}">{{ $sinHuecos($seccion['titulo']) }}</a></li>
                    @endforeach
                    <li><a href="#seccion-{{ $numeroContacto }}">{{ __('legal.comun.contacto.titulo') }}</a></li>
                </ol>
            </nav>

            @foreach ($secciones as $indice => $seccion)
                @php
                    $condicionales = collect($seccion['condicionales'] ?? [])
                        ->filter(fn ($c) => isset($valores[$c['si']]))
                        ->map(fn ($c) => $sinHuecos(strtr($c['texto'], [':valor' => $valores[$c['si']]])))
                        ->values();
                    $conLista = ! empty($seccion['items']);
                @endphp
                <section class="s-documento__seccion" id="seccion-{{ $indice + 1 }}" aria-labelledby="seccion-{{ $indice + 1 }}-titulo">
                    <h2 id="seccion-{{ $indice + 1 }}-titulo">{{ $indice + 1 }}. {{ $sinHuecos($seccion['titulo']) }}</h2>

                    @foreach ($seccion['parrafos'] ?? [] as $parrafo)
                        <p>{{ $sinHuecos($parrafo) }}</p>
                    @endforeach

                    @if ($conLista)
                        <ul class="s-lista">
                            @foreach ($seccion['items'] as $item)
                                <li>{{ $sinHuecos($item) }}</li>
                            @endforeach
                            @foreach ($condicionales as $texto)
                                <li>{{ $texto }}</li>
                            @endforeach
                        </ul>
                    @else
                        @foreach ($condicionales as $texto)
                            <p>{{ $texto }}</p>
                        @endforeach
                    @endif

                    @foreach ($seccion['parrafos_finales'] ?? [] as $parrafo)
                        <p>{{ $sinHuecos($parrafo) }}</p>
                    @endforeach
                </section>
            @endforeach

            <section class="s-documento__seccion" id="seccion-{{ $numeroContacto }}" aria-labelledby="seccion-{{ $numeroContacto }}-titulo" data-ag-legal-contacto>
                <h2 id="seccion-{{ $numeroContacto }}-titulo">{{ $numeroContacto }}. {{ __('legal.comun.contacto.titulo') }}</h2>
                <p>{{ __('legal.comun.contacto.introduccion') }}</p>
                <ul class="s-lista">
                    @foreach ($contacto as $clave => $valor)
                        <li><strong>{{ __("legal.comun.contacto.{$clave}") }}:</strong> {{ $valor }}</li>
                    @endforeach
                </ul>
            </section>

            <nav class="s-documento__pie" aria-label="{{ __('legal.comun.pie_aria_label') }}">
                <span>{{ __('legal.comun.otro_documento') }}</span>
                <a href="{{ route("legal.{$otro}") }}">{{ __("legal.{$documento}.enlace_otro") }}</a>
            </nav>
        </article>
    </div>
</x-templates.sitio-layout>
