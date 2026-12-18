{{--
    Page: solicitudes-cambio-datos/show (GET /panel/verificacion/cambios-de-datos/{solicitud}, panel.verificacion.cambios-de-datos.show)
    Ficha de una solicitud de cambio de datos personales (ADR 0088, segundo paso) — arquetipo Detalle, §6.4 de
    docs/diseno/guia_pantalla_panel.md: la persona, su cuenta (cliente o proveedor), el motivo y el antes y el después
    campo por campo. Aprobar aplica los datos propuestos; rechazar pide el motivo que la persona ve en la app.

    Datos esperados (ver SolicitudesCambioDatosController::show()): la cáscara de CascaraPanel, más
    $solicitud (SecSolicitudCambioDatos con `usuario`), $campos (list<array{campo, antes, despues}>) y $puedeResolver (bool).

    Gateada por `seguridad.solicitud_datos.ver`; aprobar y rechazar exigen además `seguridad.solicitud_datos.resolver`.
--}}
@php
    $titulo = __('seguridad.solicitudes_datos.detalle_titulo', ['id' => $solicitud->id]);
    $varianteEstado = match ($solicitud->estado->value) { 'pendiente' => 'warning', 'aprobada' => 'success', default => 'danger' };
    $cuenta = $solicitud->usuario;
@endphp
<x-templates.panel-shell :title="$titulo" :tema="$tema">
    <x-templates.panel-layout
        :menu="$menu"
        :roles="$roles"
        :rol-activo-id="$rolActivoId"
        :active-role-label="$activeRoleLabel"
        :user-name="$userName"
        :zona-horaria="$zonaHoraria ?? null"
        :notifications="$notifications"
        :menu-badges="$menuBadges"
        :version="$version"
        :vista-actual="$titulo"
    >
        <div class="ag-detalle">
            <x-organisms.page-header
                :title="$titulo"
                :subtitle="__('seguridad.solicitudes_datos.detalle_subtitulo')"
            >
                <x-slot:chip>
                    <x-atoms.badge :variant="$varianteEstado">{{ __('seguridad.solicitudes_datos.estado.'.$solicitud->estado->value) }}</x-atoms.badge>
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.verificacion.cambios-de-datos.index')" :label="__('seguridad.solicitudes_datos.volver')" />
                    @if ($puedeResolver)
                        <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#solicitud-rechazar-modal" variant="warning-outline" icon="close">
                            {{ __('seguridad.solicitudes_datos.rechazar') }}
                        </x-atoms.button>
                        <x-atoms.button type="button" data-bs-toggle="modal" data-bs-target="#solicitud-aprobar-modal" variant="success-outline" icon="check">
                            {{ __('seguridad.solicitudes_datos.aprobar') }}
                        </x-atoms.button>
                    @endif
                </x-slot:actions>
            </x-organisms.page-header>

            @if ($puedeResolver)
                <form id="solicitud-aprobar-form" method="POST" action="{{ route('panel.verificacion.cambios-de-datos.aprobar', $solicitud->id) }}" hidden>
                    @csrf
                </form>
                <x-molecules.confirm-modal
                    id="solicitud-aprobar-modal"
                    form-id="solicitud-aprobar-form"
                    :title="__('seguridad.solicitudes_datos.aprobar_titulo', ['id' => $solicitud->id])"
                    :message="__('seguridad.solicitudes_datos.aprobar_mensaje')"
                    :confirm-label="__('seguridad.solicitudes_datos.aprobar')"
                    tone="success"
                />

                <form id="solicitud-rechazar-form" method="POST" action="{{ route('panel.verificacion.cambios-de-datos.rechazar', $solicitud->id) }}" hidden>
                    @csrf
                </form>
                <x-molecules.confirm-modal
                    id="solicitud-rechazar-modal"
                    form-id="solicitud-rechazar-form"
                    :title="__('seguridad.solicitudes_datos.rechazar_titulo', ['id' => $solicitud->id])"
                    :message="__('seguridad.solicitudes_datos.rechazar_mensaje')"
                    :confirm-label="__('seguridad.solicitudes_datos.rechazar')"
                    tone="warning"
                >
                    <x-atoms.textarea
                        name="motivo"
                        id="solicitud-motivo"
                        form="solicitud-rechazar-form"
                        :label="__('seguridad.solicitudes_datos.motivo_etiqueta')"
                        :help="__('seguridad.solicitudes_datos.motivo_ayuda')"
                        :rows="3"
                        required
                    />
                </x-molecules.confirm-modal>
            @endif

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">
                    {{ $errors->first() }}
                </x-molecules.alert-strip>
            @endif

            <div class="ag-detalle__kpis">
                <x-molecules.stat-card
                    :label="__('seguridad.solicitudes_datos.kpi_antiguedad')"
                    icon="schedule"
                    :value="$solicitud->created_at?->diffForHumans(null, true) ?? '—'"
                    :foot="__('seguridad.solicitudes_datos.kpi_antiguedad_pie')"
                    :state="$varianteEstado"
                />
                <x-molecules.stat-card
                    :label="__('seguridad.solicitudes_datos.kpi_campos')"
                    icon="edit_note"
                    :value="(string) count($campos)"
                    :foot="__('seguridad.solicitudes_datos.kpi_campos_pie')"
                    state="info"
                />
            </div>

            <x-molecules.form-layout>
                <x-molecules.form-section accent="primary-2" :title="__('seguridad.solicitudes_datos.seccion_cambios')" :count="(string) count($campos)">
                    <div class="ag-form-section__field--full">
                        <x-molecules.index-table columns="minmax(0, 1fr) minmax(0, 1.2fr) minmax(0, 1.2fr)">
                            <x-slot:head>
                                <span role="columnheader">{{ __('seguridad.solicitudes_datos.col_dato') }}</span>
                                <span role="columnheader">{{ __('seguridad.solicitudes_datos.col_antes') }}</span>
                                <span role="columnheader">{{ __('seguridad.solicitudes_datos.col_despues') }}</span>
                            </x-slot:head>
                            @foreach ($campos as $fila)
                                <div class="ag-index-table__row" role="row">
                                    <span role="cell">{{ __('seguridad.solicitudes_datos.campo.'.$fila['campo']) }}</span>
                                    <span role="cell">{{ $fila['antes'] }}</span>
                                    <span role="cell"><strong>{{ $fila['despues'] }}</strong></span>
                                </div>
                            @endforeach
                        </x-molecules.index-table>
                    </div>
                </x-molecules.form-section>

                <x-slot:aside>
                    <x-molecules.form-section accent="distintivo-2" :title="__('seguridad.solicitudes_datos.seccion_solicitud')">
                        <div class="ag-detalle__campo">
                            <p class="ag-detalle__campo-label">{{ __('seguridad.solicitudes_datos.campo_persona') }}</p>
                            <p class="ag-detalle__campo-valor">{{ $cuenta?->name ?? '—' }}</p>
                        </div>
                        <div class="ag-detalle__campo">
                            <p class="ag-detalle__campo-label">{{ __('seguridad.solicitudes_datos.campo_cuenta') }}</p>
                            <p class="ag-detalle__campo-valor">{{ $cuenta !== null ? __('seguridad.solicitudes_datos.cuenta.'.$cuenta->tipo_cuenta->value) : '—' }}</p>
                        </div>
                        <div class="ag-detalle__campo">
                            <p class="ag-detalle__campo-label">{{ __('seguridad.solicitudes_datos.campo_contacto') }}</p>
                            <p class="ag-detalle__campo-valor">{{ collect([$cuenta?->telefono, $cuenta?->email])->filter()->implode(' · ') ?: '—' }}</p>
                        </div>
                        <div class="ag-detalle__campo">
                            <p class="ag-detalle__campo-label">{{ __('seguridad.solicitudes_datos.campo_fecha') }}</p>
                            <p class="ag-detalle__campo-valor">{{ $solicitud->created_at?->format('d/m/Y H:i') }}</p>
                        </div>
                        <div class="ag-detalle__campo ag-form-section__field--full">
                            <p class="ag-detalle__campo-label">{{ __('seguridad.solicitudes_datos.campo_motivo') }}</p>
                            <p class="ag-detalle__campo-valor">{{ $solicitud->motivo }}</p>
                        </div>
                        @if ($solicitud->resuelta_en !== null)
                            <div class="ag-detalle__campo ag-form-section__field--full">
                                <p class="ag-detalle__campo-label">{{ __('seguridad.solicitudes_datos.campo_resolucion') }}</p>
                                <p class="ag-detalle__campo-valor">{{ __('seguridad.solicitudes_datos.estado.'.$solicitud->estado->value) }} · {{ $solicitud->resuelta_en->format('d/m/Y H:i') }}</p>
                            </div>
                        @endif
                        @if ($solicitud->motivo_rechazo !== null)
                            <div class="ag-detalle__campo ag-form-section__field--full">
                                <p class="ag-detalle__campo-label">{{ __('seguridad.solicitudes_datos.campo_motivo_rechazo') }}</p>
                                <p class="ag-detalle__campo-valor">{{ $solicitud->motivo_rechazo }}</p>
                            </div>
                        @endif
                    </x-molecules.form-section>
                </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
