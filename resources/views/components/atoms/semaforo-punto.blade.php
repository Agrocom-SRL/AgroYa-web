{{--
    Átomo: punto de color del indicador de cuenta (ADR 0111) con su nivel en palabras; el color nunca va solo.
    Recibe el nivel ya calculado; no consulta nada.
--}}
@props(['nivel' => null])
@if ($nivel === null)
    <span {{ $attributes->class(['ag-semaforo-punto']) }}>{{ __('indicadores.sin_dato') }}</span>
@else
    <span {{ $attributes->class(['ag-semaforo-punto']) }}>
        <span class="ag-semaforo-punto__color ag-semaforo--{{ $nivel }}" aria-hidden="true"></span>
        <span>{{ __('indicadores.nivel.'.$nivel) }}</span>
    </span>
@endif
