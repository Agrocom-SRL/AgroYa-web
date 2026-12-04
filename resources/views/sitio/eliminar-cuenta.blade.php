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

    Datos: $empresa (view composer). Plazos de `config/legal.php`.
--}}
@php
    $titular = (string) config('legal.titular');
    $plazos = [
        'gracia' => (string) config('legal.eliminacion_gracia_dias'),
        'plazo' => (string) config('legal.eliminacion_plazo_dias'),
        'dias' => (string) config('legal.conservacion_verificacion_dias_sin_antecedentes'),
        'meses' => (string) config('legal.conservacion_verificacion_meses'),
        'respaldos' => (string) config('legal.respaldos_dias'),
    ];
@endphp
<x-templates.sitio-layout
    :titulo="__('sitio.eliminar_cuenta.titulo_pestana').' · '.__('ui.logo.alt')"
    :descripcion="__('sitio.eliminar_cuenta.descripcion')"
    :empresa="$empresa"
>
    <section class="s-pagina-cabecera">
        <div class="s-contenedor">
            <div class="s-pagina__cuerpo">
                <h1 class="s-pagina__titulo">{{ __('sitio.eliminar_cuenta.titulo') }}</h1>
                <p class="s-pagina__intro">{{ __('sitio.eliminar_cuenta.texto', ['titular' => $titular]) }}</p>
                <p class="s-aviso">{{ __('sitio.eliminar_cuenta.separadas') }}</p>
            </div>
        </div>
    </section>

    <div class="s-contenedor s-pagina">
        <div class="s-pagina__cuerpo">

            <section class="s-bloque s-tarjeta" aria-labelledby="eliminar-como">
                <h2 id="eliminar-como">{{ __('sitio.eliminar_cuenta.como.titulo') }}</h2>
                <ol class="s-pasos">
                    @foreach (__('sitio.eliminar_cuenta.como.pasos') as $paso)
                        <li>{{ strtr($paso, [':gracia' => $plazos['gracia']]) }}</li>
                    @endforeach
                </ol>
                <p class="s-espacio">{{ __('sitio.eliminar_cuenta.como.nota') }}</p>
            </section>

            <section class="s-bloque" aria-labelledby="eliminar-sin-acceso">
                <h2 id="eliminar-sin-acceso">{{ __('sitio.eliminar_cuenta.sin_acceso.titulo') }}</h2>
                <p>{{ __('sitio.eliminar_cuenta.sin_acceso.texto') }}</p>
                @if ($empresa['correo'])
                    <p data-ag-correo-eliminacion>{{ __('sitio.eliminar_cuenta.sin_acceso.correo', ['correo' => $empresa['correo']]) }}</p>
                @endif
                @include('sitio._contacto')
            </section>

            <section class="s-bloque" aria-labelledby="eliminar-impedimentos">
                <h2 id="eliminar-impedimentos">{{ __('sitio.eliminar_cuenta.impedimentos.titulo') }}</h2>
                <p>{{ __('sitio.eliminar_cuenta.impedimentos.texto') }}</p>
                <ul class="s-lista s-espacio">
                    @foreach (__('sitio.eliminar_cuenta.impedimentos.items') as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
                <p class="s-espacio">{{ __('sitio.eliminar_cuenta.impedimentos.nota') }}</p>
            </section>

            <section class="s-bloque" aria-labelledby="eliminar-proceso">
                <h2 id="eliminar-proceso">{{ __('sitio.eliminar_cuenta.proceso.titulo') }}</h2>
                {{-- Lo que no se deshace (pedirla y la eliminación final) va como alerta de peligro. --}}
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
