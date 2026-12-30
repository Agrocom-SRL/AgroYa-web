{{--
    Organismo: cuántas cuentas hay en cada tramo de riesgo (ADR 0111): una `stat-card` por nivel, con sus partes por
    tipo. Tocar una parte aplica esos filtros a la lista. Los niveles de uso están en el filtro «Nivel».
--}}
@props(['resumen' => [], 'filtros' => []])
@php
    $tipos = array_intersect_key(['cliente' => 'clientes', 'operador' => 'operadores'], $resumen);
    $iconos = ['vetado' => 'block', 'bloquear' => 'gpp_maybe', 'observacion' => 'visibility', 'atencion' => 'warning', 'leve' => 'info'];
@endphp
<section {{ $attributes->class(['ag-conducta__kpis']) }} aria-label="{{ __('indicadores.resumen_titulo') }}">
    @foreach ($iconos as $nivel => $icono)
        <x-molecules.stat-card
            :state="$nivel"
            :label="__('indicadores.nivel.'.$nivel)"
            :icon="$icono"
            :value="array_sum(array_map(fn (string $tipo): int => $resumen[$tipo][$nivel] ?? 0, array_keys($tipos)))"
        >
            <x-slot:pie>
                <span class="ag-conducta__partes ag-stat-card__foot--muted">
                    @foreach ($tipos as $tipo => $clave)
                        @if (! $loop->first) <span aria-hidden="true">·</span> @endif
                        <a
                            href="{{ route('panel.calificaciones.usuarios', ['tipo' => $tipo, 'nivel' => $nivel]) }}"
                            aria-label="{{ __('indicadores.filtrar_tramo', ['nivel' => __('indicadores.nivel.'.$nivel), 'tipo' => __('indicadores.'.$clave), 'total' => $resumen[$tipo][$nivel] ?? 0]) }}"
                            @if (($filtros['nivel'] ?? null) === $nivel && ($filtros['tipo'] ?? null) === $tipo) aria-current="true" @endif
                        >{{ trans_choice('indicadores.conteo.'.$clave, $resumen[$tipo][$nivel] ?? 0) }}</a>
                    @endforeach
                </span>
            </x-slot:pie>
        </x-molecules.stat-card>
    @endforeach
</section>
