{{--
    Organismo: cuántas cuentas hay en cada tramo del indicador (ADR 0111), clientes y operadores por separado.
--}}
@props(['resumen' => []])
<section {{ $attributes->class(['ag-card', 'ag-card--padded', 'ag-semaforo']) }}>
    <header class="ag-card__head">
        <h2 class="ag-card__title">{{ __('indicadores.resumen_titulo') }}</h2>
    </header>
    <div class="ag-semaforo__resumen">
        @foreach (['cliente' => 'clientes', 'operador' => 'operadores'] as $tipo => $clave)
            <div>
                <h3 class="ag-semaforo__subtitulo">{{ __('indicadores.'.$clave) }}</h3>
                <ul class="ag-semaforo__lista">
                    @foreach ($resumen[$tipo] ?? [] as $nivel => $total)
                        <li>
                            <x-atoms.semaforo-punto :nivel="$nivel" />
                            <strong>{{ $total }}</strong>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
</section>
