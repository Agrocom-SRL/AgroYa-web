{{--
    Organismo: cuántas cuentas hay en cada tramo del indicador (ADR 0111): una fila por nivel, una columna por tipo.
    Los tramos de riesgo a la vista y los de uso plegados, para que la lista quede a mano. Cada número la filtra.
--}}
@props(['resumen' => [], 'filtros' => []])
@php
    $tipos = array_intersect_key(['cliente' => 'clientes', 'operador' => 'operadores'], $resumen);
    $riesgo = ['vetado', 'bloquear', 'observacion', 'atencion', 'leve'];
    $uso = ['activo', 'nuevo', 'poco_uso', 'uso_escaso', 'sin_actividad'];
    $elegido = $filtros['nivel'] ?? null;
@endphp
<section {{ $attributes->class(['ag-card', 'ag-semaforo', 'ag-conducta__resumen']) }} aria-label="{{ __('indicadores.resumen_titulo') }}">
    @foreach (['riesgo' => $riesgo, 'uso' => $uso] as $grupo => $niveles)
        @if ($grupo === 'uso')
            <details @if (in_array($elegido, $uso, true)) open @endif>
                <summary class="ag-conducta__ver-uso">{{ __('indicadores.ver_uso') }}</summary>
        @endif
        <table class="ag-conducta__tabla">
            <thead @if ($grupo === 'uso') class="visually-hidden" @endif>
                <tr>
                    <th scope="col">{{ __('indicadores.col_nivel') }}</th>
                    @foreach ($tipos as $clave)
                        <th scope="col">{{ __('indicadores.'.$clave) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($niveles as $nivel)
                    <tr>
                        <th scope="row"><x-atoms.semaforo-punto :nivel="$nivel" /></th>
                        @foreach ($tipos as $tipo => $clave)
                            <td>
                                <a
                                    class="ag-conducta__enlace"
                                    href="{{ route('panel.calificaciones.usuarios', ['tipo' => $tipo, 'nivel' => $nivel]) }}"
                                    aria-label="{{ __('indicadores.filtrar_tramo', ['nivel' => __('indicadores.nivel.'.$nivel), 'tipo' => __('indicadores.'.$clave), 'total' => $resumen[$tipo][$nivel] ?? 0]) }}"
                                    @if ($elegido === $nivel && ($filtros['tipo'] ?? null) === $tipo) aria-current="true" @endif
                                >{{ $resumen[$tipo][$nivel] ?? 0 }}</a>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
        @if ($grupo === 'uso')
            </details>
        @endif
    @endforeach
</section>
