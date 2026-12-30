{{--
    Las decisiones manuales sobre la cuenta (ADR 0116), en la cabecera: cada botón lleva relleno el color que esa
    acción tiene en `x-molecules.row-action` y abre su confirmación (`_acciones`).
--}}
@if ($puedeReactivar && $veto === null)
    <x-atoms.button type="submit" variant="success" icon="lock_open" form="cuenta-reactivar-form">{{ __('indicadores.reactivar') }}</x-atoms.button>
@endif
@if ($puedeSuspender && $veto === null)
    <x-atoms.button type="button" variant="neutral" icon="block" data-bs-toggle="modal" data-bs-target="#cuenta-suspender-modal">{{ __('indicadores.suspender') }}</x-atoms.button>
@endif
@if ($puedeEscribir && $veto === null)
    <x-atoms.button type="button" variant="neutral" icon="mail" data-bs-toggle="modal" data-bs-target="#cuenta-escribir-modal">{{ __('indicadores.escribir') }}</x-atoms.button>
@endif
@if ($puedeVetar && $veto !== null)
    <x-atoms.button type="button" variant="success" icon="lock_open" data-bs-toggle="modal" data-bs-target="#cuenta-quitar-veto-modal">{{ __('indicadores.quitar_veto') }}</x-atoms.button>
    <x-atoms.button type="button" variant="neutral" icon="history" data-bs-toggle="modal" data-bs-target="#cuenta-renovar-veto-modal">{{ __('indicadores.renovar_veto') }}</x-atoms.button>
@endif
@if (($puedeVetar && $veto === null && ! $trabajoEnMarcha) || ($puedeEliminar && $impedimentos === []))
    <span class="ag-conducta__peligrosas">
        @if ($puedeVetar && $veto === null && ! $trabajoEnMarcha)
            <x-atoms.button type="button" variant="alert" icon="gavel" data-bs-toggle="modal" data-bs-target="#cuenta-vetar-modal">{{ __('indicadores.vetar') }}</x-atoms.button>
        @endif
        @if ($puedeEliminar && $impedimentos === [])
            <x-atoms.button type="button" variant="danger" icon="delete" data-bs-toggle="modal" data-bs-target="#cuenta-eliminar-modal">{{ __('indicadores.eliminar') }}</x-atoms.button>
        @endif
    </span>
@endif
