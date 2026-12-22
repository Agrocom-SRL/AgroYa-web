{{--
    Componente: correo con el que la cuenta entra a su app y botón «Cambiar correo» (acompaña al ADR 0089: acceso
    solo con el código por correo), compartido por las fichas de cliente, operador y proveedor.

    Datos esperados: $correo {actual (?string), url}, $modalBase (`cliente`, `operador` o `proveedor`) y $nombre.
    El controlador solo lo pasa si el rol activo tiene el permiso `*.cambiar_correo` del tipo.
    Un error de validación o un correo repetido vuelve a la ficha y se lee en el aviso de errores.
--}}
@props(['correo', 'modalBase', 'nombre', 'buttonBlock' => false])
@php
    $idForm = "{$modalBase}-correo-form";
@endphp
<div>
    <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#{{ $modalBase }}-correo-modal" variant="neutral-outline" icon="mail" :block="$buttonBlock">
        {{ __('proveedores.correo.boton') }}
    </x-atoms.button>
</div>

<form id="{{ $idForm }}" method="POST" action="{{ $correo['url'] }}" hidden>
    @csrf
</form>

<x-molecules.confirm-modal
    :id="$modalBase.'-correo-modal'"
    :form-id="$idForm"
    :title="__('proveedores.correo.titulo', ['nombre' => $nombre])"
    :message="$correo['actual'] === null
        ? __('proveedores.correo.mensaje_sin_correo')
        : __('proveedores.correo.mensaje', ['actual' => $correo['actual']])"
    :confirm-label="__('proveedores.correo.confirmar')"
    tone="neutral"
>
    <x-atoms.input
        type="email"
        name="correo"
        :id="$modalBase.'-correo-campo'"
        :form="$idForm"
        :label="__('proveedores.correo.campo')"
        :value="old('correo', '')"
        :help="__('proveedores.correo.ayuda')"
        maxlength="150"
        required
        autocomplete="off"
    />
</x-molecules.confirm-modal>
