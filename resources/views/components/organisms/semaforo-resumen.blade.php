{{--
    Organismo: cuántas cuentas hay en cada tramo del indicador (ADR 0111): una tarjeta por nivel, con sus partes por tipo.
    Los tramos de riesgo a la vista y los de uso plegados, para que la lista quede a mano. Cada número la filtra.
--}}
@props(['resumen' => [], 'filtros' => []])
@php
    $tipos = array_intersect_key(['cliente' => 'clientes', 'operador' => 'operadores'], $resumen);
    $riesgo = ['vetado', 'bloquear', 'observacion', 'atencion', 'leve'];
    $uso = ['activo', 'nuevo', 'poco_uso', 'uso_escaso', 'sin_actividad'];
    $elegido = $filtros['nivel'] ?? null;
    $iconos = [
        'vetado' => 'block', 'bloquear' => 'gpp_maybe', 'observacion' => 'visibility', 'atencion' => 'warning', 'leve' => 'info',
        'activo' => 'check_circle', 'nuevo' => 'person_add', 'poco_uso' => 'schedule', 'uso_escaso' => 'hourglass_bottom', 'sin_actividad' => 'bedtime',
    ];
@endphp
<section {{ $attributes->class(['ag-conducta__resumen']) }} aria-label="{{ __('indicadores.resumen_titulo') }}">
    @foreach (['riesgo' => $riesgo, 'uso' => $uso] as $grupo => $niveles)
        @if ($grupo === 'uso')
            <details @if (in_array($elegido, $uso, true)) open @endif>
                <summary class="ag-conducta__ver-uso">{{ __('indicadores.ver_uso') }}</summary>
        @endif
        <div class="ag-conducta__kpis">
            @foreach ($niveles as $nivel)
                @php $total = array_sum(array_map(fn (string $tipo): int => $resumen[$tipo][$nivel] ?? 0, array_keys($tipos))); @endphp
                {{-- En cero queda atenuada (solo el tinte), no transparente: se sigue leyendo. --}}
                <x-molecules.stat-card
                    :nivel="$nivel"
                    :relleno="$total > 0 ? 'solido' : 'tinte'"
                    :label="__('indicadores.nivel.'.$nivel)"
                    :icon="$iconos[$nivel]"
                    :value="$total"
                >
                    <x-slot:pie>
                        <span class="ag-conducta__partes">
                            @foreach ($tipos as $tipo => $clave)
                                @if (! $loop->first) <span aria-hidden="true">·</span> @endif
                                <a
                                    href="{{ route('panel.calificaciones.usuarios', ['tipo' => $tipo, 'nivel' => $nivel]) }}"
                                    aria-label="{{ __('indicadores.filtrar_tramo', ['nivel' => __('indicadores.nivel.'.$nivel), 'tipo' => __('indicadores.'.$clave), 'total' => $resumen[$tipo][$nivel] ?? 0]) }}"
                                    @if ($elegido === $nivel && ($filtros['tipo'] ?? null) === $tipo) aria-current="true" @endif
                                >{{ trans_choice('indicadores.conteo.'.$clave, $resumen[$tipo][$nivel] ?? 0) }}</a>
                            @endforeach
                        </span>
                    </x-slot:pie>
                </x-molecules.stat-card>
            @endforeach
        </div>
        @if ($grupo === 'uso')
            </details>
        @endif
    @endforeach
</section>
