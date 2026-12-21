{{--
    Sección: Notificaciones y disponibilidad (ADR 0096 F6)

    Muestra las preferencias de avisos y, para operadores, disponibilidad y filtros. Compartida por
    las fichas de Clientes y Operadores (ver nota de
    resources/views/components/organisms/cuentas/seccion-dispositivos-y-sesiones.blade.php).

    Props:
    - $preferenciaAvisos: array{general: bool, silencio: array, categorias: list<array>} — mismo catálogo que `GET /api/preferencias/avisos`
    - $preferenciaOperador: ?array disponibilidad, hectáreas, filtros (solo operadores)
    - $esOperador: bool
--}}
@props(['preferenciaAvisos', 'preferenciaOperador', 'esOperador'])
<x-molecules.form-section accent="info" :title="__('solicitudes.cuentas.seccion_notificaciones')" :count="null">
    <div class="ag-form-section__field--full">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            @forelse($preferenciaAvisos['categorias'] as $categoria)
                <div style="display: flex; align-items: center; gap: 0.5rem;">
                    <x-atoms.icon :name="$categoria['activo'] ? 'notifications_active' : 'notifications_off'" />
                    <span>{{ $categoria['titulo'] }}</span>
                </div>
            @empty
                <p class="ag-detalle__campo-valor">{{ __('solicitudes.cuentas.preferencias_no_disponibles') }}</p>
            @endforelse
        </div>

        @if ($esOperador && $preferenciaOperador)
            <div style="margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--ag-color-border);">
                <p class="ag-detalle__campo-label">{{ __('solicitudes.cuentas.operador_disponible') }}</p>
                <p class="ag-detalle__campo-valor">
                    {{ $preferenciaOperador['nuevas_solicitudes'] ? __('solicitudes.cuentas.operador_si') : __('solicitudes.cuentas.operador_no') }}
                </p>
                @if ($preferenciaOperador['hectareas_minimas'])
                    <p class="ag-detalle__campo-label">{{ __('solicitudes.cuentas.operador_hectareas_minimas') }}</p>
                    <p class="ag-detalle__campo-valor">{{ $preferenciaOperador['hectareas_minimas'] }} ha</p>
                @endif
            </div>
        @endif
    </div>
</x-molecules.form-section>
