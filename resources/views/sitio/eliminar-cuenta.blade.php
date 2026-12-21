{{--
    Page: eliminar cuenta (GET /eliminar-cuenta, sitio.eliminar-cuenta). Pública
    y sin sesión: Google Play la exige como URL web de eliminación de datos y
    sirve de «Privacy Choices URL» en App Store (`docs/politicas/
    tiendas-y-privacidad.md` §1.6). Explica cómo eliminar la cuenta desde la app,
    qué se borra, los días de arrepentimiento y qué se conserva
    (`docs/politicas/eliminacion_de_cuenta.md`).

    Todavía no hay un endpoint público para pedir la eliminación sin entrar a la
    app (el flujo con código por la web está decidido pero no construido), así
    que esta página no tiene formulario: deriva a la app, a soporte y a la oficina.

    Datos (`App\Dominios\Legal\Infraestructura\Http\Controllers\Web\DocumentoPublicoController::eliminarCuenta`):
    - $empresa (view composer).
    - $version (App\Dominios\Legal\Contratos\VersionLegalVigente, documento `eliminacion_cuenta`): trae `titulo`,
      `titulo_pestana`, `introduccion` y `secciones` («Cómo eliminarla desde la app», «Si no puedes entrar a la
      app», «Cuándo todavía no se puede»), con el mismo marcador `:valor` de condicionales que usa
      `legal.documento` para el correo de contacto.

    La línea de tiempo «Qué pasa al pedirla» (con avisos de peligro irreversibles) y la tabla «Qué se elimina y qué
    se conserva» no caben en la forma genérica de secciones (avisos de peligro, columnas propias) y quedan fijas
    acá, leídas directo de `lang/es/sitio.php` — no se editan desde el panel (ver README del PR).
--}}
@php
    $contenido = $version->contenido;
    $titulo = (string) ($contenido['titulo'] ?? '');
    $tituloPestana = (string) ($contenido['titulo_pestana'] ?? $titulo);
    $secciones = $contenido['secciones'] ?? [];

    $plazos = [
        'gracia' => (string) config('legal.eliminacion_gracia_dias'),
        'plazo' => (string) config('legal.eliminacion_plazo_dias'),
        'dias' => (string) config('legal.conservacion_verificacion_dias_sin_antecedentes'),
        'meses' => (string) config('legal.conservacion_verificacion_meses'),
        'respaldos' => (string) config('legal.respaldos_dias'),
    ];
    $reemplazos = [':titular' => (string) config('legal.titular'), ':gracia' => $plazos['gracia'], ':plazo' => $plazos['plazo']];
    $sinHuecos = fn (string $texto): string => strtr($texto, $reemplazos);

    // Condicional ':valor': solo se muestra si el dato está configurado (Sistema › Datos de la empresa).
    $valores = array_filter(['correo' => $empresa['correo'] ?? null], fn ($valor): bool => is_string($valor) && trim($valor) !== '');
@endphp
<x-templates.sitio-layout
    :titulo="$tituloPestana.' · '.__('ui.logo.alt')"
    :descripcion="__('sitio.eliminar_cuenta.descripcion')"
    :empresa="$empresa"
>
    <section class="s-pagina-cabecera">
        <div class="s-contenedor">
            <div class="s-pagina__cuerpo">
                <h1 class="s-pagina__titulo">{{ $titulo }}</h1>
                @foreach ($contenido['introduccion'] ?? [] as $indice => $parrafo)
                    <p class="{{ $indice === 0 ? 's-pagina__intro' : 's-aviso' }}">{{ $sinHuecos($parrafo) }}</p>
                @endforeach
            </div>
        </div>
    </section>

    <div class="s-contenedor s-pagina">
        <div class="s-pagina__cuerpo">

            @foreach ($secciones as $indice => $seccion)
                @php
                    $condicionales = collect($seccion['condicionales'] ?? [])
                        ->filter(fn ($c) => isset($valores[$c['si']]))
                        ->map(fn ($c) => $sinHuecos(strtr($c['texto'], [':valor' => $valores[$c['si']]])))
                        ->values();
                @endphp
                <section class="s-bloque s-tarjeta" aria-labelledby="eliminar-seccion-{{ $indice }}">
                    <h2 id="eliminar-seccion-{{ $indice }}">{{ $sinHuecos($seccion['titulo']) }}</h2>

                    @foreach ($seccion['parrafos'] ?? [] as $parrafo)
                        <p>{{ $sinHuecos($parrafo) }}</p>
                    @endforeach

                    @if (! empty($seccion['items']))
                        <ol class="s-pasos">
                            @foreach ($seccion['items'] as $item)
                                <li>{{ $sinHuecos($item) }}</li>
                            @endforeach
                        </ol>
                    @endif

                    @foreach ($condicionales as $texto)
                        <p data-ag-correo-eliminacion>{{ $texto }}</p>
                    @endforeach

                    @if ($condicionales->isNotEmpty() || ! empty($seccion['condicionales']))
                        @include('sitio._contacto')
                    @endif

                    @foreach ($seccion['parrafos_finales'] ?? [] as $parrafo)
                        <p class="s-espacio">{{ $sinHuecos($parrafo) }}</p>
                    @endforeach
                </section>
            @endforeach

            {{-- Bloque fijo: línea de tiempo con avisos de peligro — no cabe en la forma genérica de secciones. --}}
            <section class="s-bloque" aria-labelledby="eliminar-proceso">
                <h2 id="eliminar-proceso">{{ __('sitio.eliminar_cuenta.proceso.titulo') }}</h2>
                <div class="s-linea-tiempo">
                    @foreach (__('sitio.eliminar_cuenta.proceso.pasos') as $paso)
                        @if ($paso['peligro'] ?? false)
                            @include('sitio._alerta-peligro', [
                                'titulo' => strtr($paso['titulo'], [':gracia' => $plazos['gracia']]),
                                'texto' => strtr($paso['texto'], [':plazo' => $plazos['plazo']]),
                            ])
                        @else
                            <div class="s-tarjeta">
                                <h3>{{ strtr($paso['titulo'], [':gracia' => $plazos['gracia']]) }}</h3>
                                <p>{{ strtr($paso['texto'], [':plazo' => $plazos['plazo']]) }}</p>
                            </div>
                        @endif
                    @endforeach
                </div>
            </section>

            {{-- Bloque fijo: tabla de dos columnas — no cabe en la forma genérica de secciones. --}}
            <section class="s-bloque" aria-labelledby="eliminar-datos">
                <h2 id="eliminar-datos">{{ __('sitio.eliminar_cuenta.datos.titulo') }}</h2>
                <table class="s-tabla">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('sitio.eliminar_cuenta.datos.columna_dato') }}</th>
                            <th scope="col">{{ __('sitio.eliminar_cuenta.datos.columna_destino') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (__('sitio.eliminar_cuenta.datos.filas') as $fila)
                            <tr>
                                <td>{{ $fila['dato'] }}</td>
                                <td>{{ strtr($fila['destino'], [':dias' => $plazos['dias'], ':meses' => $plazos['meses'], ':respaldos' => $plazos['respaldos']]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="s-espacio">{{ __('sitio.eliminar_cuenta.datos.nota') }}</p>
            </section>

            <section class="s-bloque" aria-label="{{ __('sitio.eliminar_cuenta.volver.titulo') }}">
                @include('sitio._alerta-peligro', [
                    'titulo' => __('sitio.eliminar_cuenta.volver.titulo'),
                    'texto' => __('sitio.eliminar_cuenta.volver.texto'),
                    'nivel' => 2,
                ])
                <p class="s-espacio">{{ __('sitio.eliminar_cuenta.mas') }} <a href="{{ route('legal.privacidad') }}">{{ __('sitio.eliminar_cuenta.politica') }}</a>.</p>
            </section>
        </div>
    </div>
</x-templates.sitio-layout>
