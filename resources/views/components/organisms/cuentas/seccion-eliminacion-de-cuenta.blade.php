{{--
    Sección: Eliminación de cuenta (ADR 0096 F6, ADR 0047)

    Muestra el estado de una solicitud de eliminación de cuenta. Compartida por las fichas de
    Clientes y Operadores (ver nota de resources/views/components/organisms/cuentas/seccion-dispositivos-y-sesiones.blade.php).

    Props:
    - $eliminacion: ?array estado de la solicitud
--}}
@props(['eliminacion'])
@if ($eliminacion)
    <x-molecules.form-section accent="alert" :title="__('solicitudes.cuentas.seccion_eliminacion')" :count="null">
        <div class="ag-form-section__field--full">
            <div class="ag-detalle__campo">
                <p class="ag-detalle__campo-label">{{ __('solicitudes.cuentas.eliminacion_estado') }}</p>
                <p class="ag-detalle__campo-valor">
                    <x-atoms.badge :variant="$eliminacion['estado'] === 'solicitada' ? 'info' : ($eliminacion['estado'] === 'ejecutada' ? 'success' : 'warning')">
                        {{ __("solicitudes.cuentas.eliminacion_{$eliminacion['estado']}") }}
                    </x-atoms.badge>
                </p>
            </div>
            <div class="ag-detalle__campo">
                <p class="ag-detalle__campo-label">{{ __('solicitudes.cuentas.eliminacion_solicitada') }}</p>
                <p class="ag-detalle__campo-valor">{{ $eliminacion['solicitada_en']->format('d/m/Y H:i') }}</p>
            </div>
            @if ($eliminacion['ejecutada_en'])
                <div class="ag-detalle__campo">
                    <p class="ag-detalle__campo-label">{{ __('solicitudes.cuentas.eliminacion_ejecutada') }}</p>
                    <p class="ag-detalle__campo-valor">{{ $eliminacion['ejecutada_en']->format('d/m/Y H:i') }}</p>
                </div>
            @else
                <div class="ag-detalle__campo">
                    <p class="ag-detalle__campo-label">{{ __('solicitudes.cuentas.eliminacion_ejecutar_desde') }}</p>
                    <p class="ag-detalle__campo-valor">{{ $eliminacion['ejecutar_desde']->format('d/m/Y H:i') }}</p>
                </div>
            @endif
        </div>
    </x-molecules.form-section>
@endif
