{{--
    Componente: marca «en espera» y botón para ponerla o quitarla (ADR 0066), compartido por las fichas de cliente, operador y proveedor.

    Datos esperados: $espera {desde, motivo, por, puede, url}, $modalBase (`cliente`, `operador` o `proveedor`) y $nombre.
    El permiso lo verifica el controlador; acá solo se dibuja lo que $espera['puede'] deja ver.
--}}
@props(['espera', 'modalBase', 'nombre', 'buttonBlock' => false])
@php
    $enEspera = $espera['desde'] !== null;
    $lado = $modalBase === 'cliente' ? 'cliente' : 'proveedor';
    $accion = $enEspera ? 'quitar' : 'poner';
    $idForm = "{$modalBase}-espera-form";
@endphp
@if ($enEspera)
    <x-molecules.alert-strip variant="warning" icon="pause_circle">
        {{ $espera['por'] === null
            ? __('proveedores.aprobacion.espera.marca_sin_autor', ['fecha' => $espera['desde']->format('d/m/Y H:i'), 'motivo' => $espera['motivo']])
            : __('proveedores.aprobacion.espera.marca', ['fecha' => $espera['desde']->format('d/m/Y H:i'), 'autor' => $espera['por'], 'motivo' => $espera['motivo']]) }}
        {{ __('proveedores.aprobacion.espera.explicacion_'.$lado) }}
    </x-molecules.alert-strip>
@endif

@if ($espera['puede'])
    <div>
        <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#{{ $modalBase }}-espera-modal" variant="neutral-outline" :icon="$enEspera ? 'play_circle' : 'pause_circle'" :block="$buttonBlock">
            {{ __('proveedores.aprobacion.espera.'.$accion.'_boton') }}
        </x-atoms.button>
    </div>

    <form id="{{ $idForm }}" method="POST" action="{{ $espera['url'] }}" hidden>
        @csrf
        <input type="hidden" name="accion" value="{{ $accion }}">
    </form>

    <x-molecules.confirm-modal
        :id="$modalBase.'-espera-modal'"
        :form-id="$idForm"
        :title="__('proveedores.aprobacion.espera.'.$accion.'_titulo', ['nombre' => $nombre])"
        :message="__('proveedores.aprobacion.espera.'.$accion.'_mensaje')"
        :confirm-label="__('proveedores.aprobacion.espera.'.$accion.'_boton')"
        tone="neutral"
    >
        <x-atoms.textarea
            name="motivo"
            :id="$modalBase.'-espera-motivo'"
            :form="$idForm"
            :label="__('proveedores.aprobacion.espera.motivo_etiqueta')"
            :help="__('proveedores.aprobacion.espera.motivo_ayuda')"
            :rows="3"
            required
        />
    </x-molecules.confirm-modal>
@endif
