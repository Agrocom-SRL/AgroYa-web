{{--
    Átomo: punto de color del indicador de cuenta (ADR 0111) con su nivel en palabras; el color nunca va solo.
    Recibe el nivel ya calculado; no consulta nada.
--}}
@props(['nivel' => null])
@if ($nivel === null || $nivel === 'excluida')
    <span {{ $attributes->class(['ag-semaforo-punto']) }}>{{ __($nivel === null ? 'indicadores.sin_calcular' : 'indicadores.sin_dato') }}</span>
@else
    <span {{ $attributes->class(['ag-semaforo-punto']) }}>
        <span
            @class([
                'ag-semaforo-punto__color',
                'ag-semaforo--'.$nivel,
                // Rombo para el lado del riesgo y círculo para el uso: no se distinguen solo por el color.
                'ag-semaforo-punto__color--riesgo' => in_array($nivel, ['vetado', 'bloquear', 'observacion', 'atencion', 'leve'], true),
            ])
            aria-hidden="true"
        ></span>
        <span>{{ __('indicadores.nivel.'.$nivel) }}</span>
    </span>
@endif
