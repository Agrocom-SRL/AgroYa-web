{{--
    Organismo: tarjeta del indicador de cuenta (ADR 0111) para las fichas. Barra no editable, marcador, nivel en
    palabras y el porqué. Recibe los datos resueltos (`IndicadoresDeCuentas::deFicha()`); con `null` no se pinta.
--}}
@props(['indicador' => null])
@if ($indicador !== null)
    @php
        // El extremo negro es solo del vetado: sin veto, el marcador se queda como mucho en el rojo.
        $marcador = $indicador['nivel'] === 'vetado' ? 0 : max(9, ($indicador['posicion'] + 100) / 2);
    @endphp
    <section {{ $attributes->class(['ag-card', 'ag-card--padded', 'ag-semaforo']) }}>
        <header class="ag-card__head">
            <h2 class="ag-card__title">{{ __('indicadores.titulo') }}</h2>
        </header>
        <x-atoms.semaforo-punto :nivel="$indicador['nivel']" />
        <div
            class="ag-semaforo__barra"
            role="img"
            aria-label="{{ __('indicadores.nivel.'.$indicador['nivel']) }}. {{ __('indicadores.posicion', ['posicion' => $indicador['posicion']]) }}"
        >
            <span class="ag-semaforo__marcador ag-semaforo--{{ $indicador['nivel'] }}" style="--ag-semaforo-posicion: {{ $marcador }}%"></span>
        </div>
        <div class="ag-semaforo__extremos" aria-hidden="true">
            <span>{{ __('indicadores.extremo_riesgo') }}</span>
            <span>{{ __('indicadores.extremo_centro') }}</span>
            <span>{{ __('indicadores.extremo_inactividad') }}</span>
        </div>
        <p>
            @if ($indicador['ultima_actividad'])
                {{ __('indicadores.ultima_actividad', ['fecha' => $indicador['ultima_actividad']->format('d/m/Y')]) }}
            @else
                {{ __('indicadores.sin_ultima_actividad') }}
            @endif
        </p>
        <h3 class="ag-semaforo__subtitulo">{{ __('indicadores.motivos') }}</h3>
        @if ($indicador['nivel'] === 'vetado')
            <p>{{ __('indicadores.vetado') }}</p>
        @endif
        @if ($indicador['nivel'] === 'vetado' && $indicador['hechos'] === [])
        @elseif ($indicador['hechos'] === [] && ($indicador['promedio']['puntos'] ?? 0) === 0 && ($indicador['ocultos'] ?? 0) === 0)
            <x-molecules.empty-state icon="task_alt" :title="__('indicadores.sin_hechos_corto')" :detail="__('indicadores.sin_hechos', ['dias' => config('indicadores.ventana_dias')])" />
        @elseif ($indicador['hechos'] !== [] || ($indicador['promedio']['puntos'] ?? 0) > 0)
            <ul>
                @foreach ($indicador['hechos'] as $hecho)
                    <li>
                        {{ $hecho['fecha']->format('d/m/Y') }} · {{ __('indicadores.hecho.'.$hecho['tipo']) }} ({{ trans_choice('indicadores.puntos', $hecho['puntos']) }})
                        @if ($hecho['url'])
                            <a class="ag-conducta__enlace" href="{{ $hecho['url'] }}">{{ __('indicadores.ver_origen') }}</a>
                        @endif
                    </li>
                @endforeach
                @if (($indicador['promedio']['puntos'] ?? 0) > 0)
                    <li>{{ __('indicadores.promedio', $indicador['promedio']) }} ({{ trans_choice('indicadores.puntos', $indicador['promedio']['puntos']) }})</li>
                @endif
            </ul>
        @endif
        @if (($indicador['ocultos'] ?? 0) > 0)
            <p>{{ trans_choice('indicadores.ocultos', $indicador['ocultos']) }}</p>
        @endif
        <p class="ag-semaforo__nota">{{ __('indicadores.informativo') }}</p>
    </section>
@endif
