{{--
    Componente: botón para marcar o quitar a un operador del equipo Agrocom (ADR 0119), con su confirmación.

    Datos esperados: $marca {marcado (bool), url} y $nombre. El controlador solo lo pasa si el rol activo tiene
    `proveedores.operador.marcar_agrocom`.
--}}
@props(['marca', 'nombre'])
<div>
    <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#operador-agrocom-modal" variant="neutral-outline" :icon="$marca['marcado'] ? 'group_remove' : 'group_add'" block>
        {{ __($marca['marcado'] ? 'proveedores.agrocom.quitar' : 'proveedores.agrocom.marcar') }}
    </x-atoms.button>
</div>

<form id="operador-agrocom-form" method="POST" action="{{ $marca['url'] }}" hidden>
    @csrf
    <input type="hidden" name="marcado" value="{{ $marca['marcado'] ? 0 : 1 }}">
</form>

<x-molecules.confirm-modal
    id="operador-agrocom-modal"
    form-id="operador-agrocom-form"
    :title="__($marca['marcado'] ? 'proveedores.agrocom.quitar_titulo' : 'proveedores.agrocom.marcar_titulo', ['nombre' => $nombre])"
    :message="__($marca['marcado'] ? 'proveedores.agrocom.quitar_mensaje' : 'proveedores.agrocom.marcar_mensaje')"
    :confirm-label="__($marca['marcado'] ? 'proveedores.agrocom.quitar' : 'proveedores.agrocom.marcar')"
    tone="neutral"
/>
