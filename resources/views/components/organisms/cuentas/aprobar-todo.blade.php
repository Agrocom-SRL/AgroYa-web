{{--
    Componente: confirmación de «Aprobar todo» de una ficha de cuenta (ADR 0103). Muestra lo que se aprueba, lo que
    falta (solo informa) y lo que no cambia; el motivo es opcional. El botón que lo abre vive en el encabezado de la
    ficha (`data-bs-target="#…-aprobar-todo-modal"`).

    Espera:
    - $resumen (ResumenDeAprobacionTotal), $nombre (string).
    - $url (string): a dónde se envía la decisión (POST).
    - $modalBase (string): prefijo del id del modal.
--}}
@props(['resumen', 'nombre', 'url', 'modalBase'])
@php
    $formId = "{$modalBase}-aprobar-todo-form";
    $grupos = array_filter([
        'por_aprobar' => $resumen->porAprobar,
        'faltan' => $resumen->faltan,
        'no_se_tocan' => $resumen->noSeTocan,
    ]);
@endphp
<form id="{{ $formId }}" method="POST" action="{{ $url }}" hidden>
    @csrf
    <input type="hidden" name="huella" value="{{ $resumen->huella() }}">
</form>

<x-molecules.confirm-modal
    :id="$modalBase.'-aprobar-todo-modal'"
    :form-id="$formId"
    :title="__('aprobacion.total.titulo', ['nombre' => $nombre])"
    :message="__('aprobacion.total.mensaje')"
    :confirm-label="__('aprobacion.total.boton')"
    tone="success"
>
    @foreach ($grupos as $grupo => $elementos)
        <div class="ag-detalle__campo">
            <p class="ag-detalle__campo-label">{{ __('aprobacion.total.'.$grupo) }}</p>
            <ul class="ag-lista-estados">
                @foreach ($elementos as $elemento)
                    <li>{{ $elemento }}</li>
                @endforeach
            </ul>
        </div>
    @endforeach
    <x-atoms.textarea
        name="motivo"
        :id="$modalBase.'-aprobar-todo-motivo'"
        :form="$formId"
        :label="__('aprobacion.total.motivo_etiqueta')"
        :help="__('aprobacion.total.motivo_ayuda')"
        :rows="3"
        maxlength="255"
    />
</x-molecules.confirm-modal>
