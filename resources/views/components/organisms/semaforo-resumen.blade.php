{{--
    Organismo: cuántas cuentas hay en cada tramo del indicador (ADR 0111), clientes y operadores por separado.
--}}
@props(['resumen' => [], 'filtros' => []])
<section {{ $attributes->class(['ag-card', 'ag-card--padded', 'ag-semaforo']) }}>
    <header class="ag-card__head">
        <h2 class="ag-card__title">{{ __('indicadores.resumen_titulo') }}</h2>
    </header>
    <div class="ag-semaforo__resumen">
        @foreach (array_intersect_key(['cliente' => 'clientes', 'operador' => 'operadores'], $resumen) as $tipo => $clave)
            <div>
                <h3 class="ag-semaforo__subtitulo">{{ __('indicadores.'.$clave) }}</h3>
                <ul class="ag-semaforo__lista">
                    @foreach ($resumen[$tipo] ?? [] as $nivel => $total)
                        <li>
                            <a
                                href="{{ route('panel.calificaciones.usuarios', ['tipo' => $tipo, 'nivel' => $nivel]) }}"
                                @if (($filtros['nivel'] ?? null) === $nivel && ($filtros['tipo'] ?? null) === $tipo) aria-current="true" @endif
                            >
                                <x-atoms.semaforo-punto :nivel="$nivel" />
                                <strong>{{ $total }}</strong>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</section>
