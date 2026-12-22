{{--
    Componente: celular con el que la cuenta entra a su app y botón «Cambiar celular» (ADR 0082, enmienda del
    2026-12-16), compartido por las fichas de cliente, operador y proveedor.

    Datos esperados: $celular {actual (?string, E.164), url}, $modalBase (`cliente`, `operador` o `proveedor`) y $nombre.
    El controlador solo lo pasa si el rol activo tiene el permiso `*.cambiar_celular` del tipo.
    Un error de validación o un celular repetido vuelve a la ficha y se lee en el aviso de errores.
--}}
@props(['celular', 'modalBase', 'nombre', 'buttonBlock' => false])
@php
    $idForm = "{$modalBase}-celular-form";
@endphp
<div>
    <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#{{ $modalBase }}-celular-modal" variant="neutral-outline" icon="smartphone" :block="$buttonBlock">
        {{ __('proveedores.celular.boton') }}
    </x-atoms.button>
</div>

<form id="{{ $idForm }}" method="POST" action="{{ $celular['url'] }}" hidden>
    @csrf
</form>

<x-molecules.confirm-modal
    :id="$modalBase.'-celular-modal'"
    :form-id="$idForm"
    :title="__('proveedores.celular.titulo', ['nombre' => $nombre])"
    :message="$celular['actual'] === null
        ? __('proveedores.celular.mensaje_sin_celular')
        : __('proveedores.celular.mensaje', ['actual' => $celular['actual']])"
    :confirm-label="__('proveedores.celular.confirmar')"
    tone="neutral"
>
    <x-atoms.input
        type="tel"
        name="telefono"
        :id="$modalBase.'-celular-telefono'"
        :form="$idForm"
        :label="__('proveedores.celular.campo')"
        :value="old('telefono', '')"
        :help="__('proveedores.celular.ayuda')"
        maxlength="30"
        required
        autocomplete="off"
    />
</x-molecules.confirm-modal>
