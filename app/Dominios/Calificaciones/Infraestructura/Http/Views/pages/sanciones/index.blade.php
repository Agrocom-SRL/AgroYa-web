{{--
    Page: sanciones/index (GET /panel/calificaciones/penalizaciones)
    Penalizaciones provisionales por rescisión y restricciones de cuenta (ADR 0058): arquetipo Listado, §6.2
    de docs/diseno/guia_pantalla_panel.md — cabecera → toolbar → tablas. Dos entidades relacionadas, cada una
    con su tabla. Cada decisión pide un motivo y queda como registro del administrador.

    Datos esperados (ver SancionesController::index()): la cáscara de CascaraPanel, más:
    - $penalizaciones (Collection<Penalizacion>) provisionales sin resolver, con sus evidencias.
    - $restricciones (Collection<Restriccion>) con `situacion` (propuesta, vigente, vencida, rechazada, levantada) y su apelación.
    - $filtros (array{q: string}) la búsqueda por número de servicio o motivo.
    - $puedeResolver (bool).

    Gateada por `calificaciones.sancion.ver`, verificado server-side; resolver exige `calificaciones.sancion.resolver`.
--}}
<x-templates.panel-shell :title="__('calificaciones.panel.titulo')" :tema="$tema">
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
        :vista-actual="__('calificaciones.panel.titulo')"
    >
        <div class="ag-solicitudes">
            <x-organisms.page-header :title="__('calificaciones.panel.titulo')" />

            <x-molecules.tabs :items="$pestanas" class="ag-conducta__pestanas" />

            <p class="ag-conducta__explica">{{ __('calificaciones.sanciones.subtitulo') }}</p>

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">
                    {{ $errors->first() }}
                </x-molecules.alert-strip>
            @endif

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @php
                $hayFiltrosActivos = $filtros['q'] !== null && $filtros['q'] !== '';
            @endphp

            @if ($hayFiltrosActivos || $penalizaciones->isNotEmpty() || $restricciones->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.calificaciones.penalizaciones')"
                        :active-count="0"
                    />

                    <x-molecules.table-search
                        :action="route('panel.calificaciones.penalizaciones')"
                        :value="$filtros['q']"
                        :placeholder="__('calificaciones.sanciones.busqueda_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                    />
                </div>
            @endif

            <x-molecules.section-head :title="__('calificaciones.sanciones.penalizaciones_titulo')" />

            @if ($penalizaciones->isEmpty())
                @if ($hayFiltrosActivos)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('calificaciones.sanciones.penalizaciones_filtro_vacio_titulo')"
                        :detail="__('calificaciones.sanciones.penalizaciones_filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="gavel"
                        :title="__('calificaciones.sanciones.penalizaciones_vacio_titulo')"
                        :detail="__('calificaciones.sanciones.penalizaciones_vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="minmax(0, 1fr) minmax(0, 1fr) minmax(0, 2fr) minmax(0, 1fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader">{{ __('calificaciones.sanciones.col_servicio') }}</span>
                        <span role="columnheader">{{ __('calificaciones.sanciones.col_causa') }}</span>
                        <span role="columnheader">{{ __('calificaciones.sanciones.col_evidencia') }}</span>
                        <span role="columnheader">{{ __('calificaciones.sanciones.col_plazo') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($penalizaciones as $penalizacion)
                        @php $formulario = 'penalizacion-resolver-'.$penalizacion->id; @endphp
                        <div class="ag-index-table__row" role="row">
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">{{ __('calificaciones.sanciones.de_servicio', ['solicitud' => $penalizacion->solicitud_id]) }}</span>
                                <span class="ag-solicitudes__sub">{{ __('calificaciones.sanciones.rescindio_'.$penalizacion->parte) }} · {{ __('calificaciones.sanciones.tramo_'.$penalizacion->tramo) }} · {{ __('calificaciones.sanciones.peso_y_puntos', ['peso' => $penalizacion->peso, 'puntos' => $penalizacion->puntos]) }}</span>
                            </span>
                            <span role="cell">{{ __('calificaciones.sanciones.causa_'.$penalizacion->causa) }}</span>
                            <span role="cell">
                                <span class="ag-solicitudes__sub">{{ __('calificaciones.sanciones.motivo_rescision', ['motivo' => $penalizacion->motivo]) }}</span>
                                @forelse ($penalizacion->evidencias as $evidencia)
                                    <span>{{ $evidencia->texto }}</span>
                                @empty
                                    <span class="ag-solicitudes__sub">{{ __('calificaciones.sanciones.sin_evidencia') }}</span>
                                @endforelse
                            </span>
                            <span role="cell">{{ $penalizacion->evidencia_hasta?->format('d/m/Y H:i') }}</span>
                            <span role="cell" class="ag-index-table__acciones">
                                @if ($puedeResolver)
                                    <form id="{{ $formulario }}" method="POST" action="{{ route('panel.sanciones.penalizaciones.resolver', $penalizacion->id) }}" hidden>
                                        @csrf
                                    </form>
                                    <x-molecules.confirm-modal
                                        :id="'penalizacion-resolver-modal-'.$penalizacion->id"
                                        :form-id="$formulario"
                                        :title="__('calificaciones.sanciones.resolver_titulo')"
                                        :message="__('calificaciones.sanciones.resolver_mensaje')"
                                        :confirm-label="__('calificaciones.sanciones.resolver')"
                                        tone="neutral"
                                    >
                                        <x-atoms.select
                                            name="decision"
                                            :id="'penalizacion-decision-'.$penalizacion->id"
                                            :form="$formulario"
                                            :label="__('calificaciones.sanciones.decision_etiqueta')"
                                            :options="[
                                                'exonerada' => __('calificaciones.sanciones.decision_exonerada'),
                                                'confirmada' => __('calificaciones.sanciones.decision_confirmada'),
                                                'trasladada' => __('calificaciones.sanciones.decision_trasladada'),
                                            ]"
                                            required
                                        />
                                        <x-atoms.textarea
                                            name="motivo"
                                            :id="'penalizacion-motivo-'.$penalizacion->id"
                                            :form="$formulario"
                                            :label="__('calificaciones.panel.motivo_etiqueta')"
                                            :help="__('calificaciones.panel.motivo_ayuda')"
                                            :rows="3"
                                            required
                                        />
                                    </x-molecules.confirm-modal>
                                    <x-organisms.row-actions>
                                        <x-slot:transiciones>
                                            <x-molecules.row-action kind="transicion" tone="neutral" :modal="'penalizacion-resolver-modal-'.$penalizacion->id" icon="gavel" :label="__('calificaciones.sanciones.resolver')" />
                                        </x-slot:transiciones>
                                    </x-organisms.row-actions>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>
            @endif

            <x-molecules.section-head :title="__('calificaciones.sanciones.restricciones_titulo')" />

            @if ($restricciones->isEmpty())
                @if ($hayFiltrosActivos)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('calificaciones.sanciones.restricciones_filtro_vacio_titulo')"
                        :detail="__('calificaciones.sanciones.restricciones_filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="shield"
                        :title="__('calificaciones.sanciones.restricciones_vacio_titulo')"
                        :detail="__('calificaciones.sanciones.restricciones_vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="minmax(0, 1fr) minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1.4fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader">{{ __('calificaciones.sanciones.col_cuenta') }}</span>
                        <span role="columnheader">{{ __('calificaciones.sanciones.col_propuesta') }}</span>
                        <span role="columnheader">{{ __('calificaciones.sanciones.col_situacion') }}</span>
                        <span role="columnheader">{{ __('calificaciones.sanciones.col_apelacion') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($restricciones as $restriccion)
                        @php
                            $formulario = 'restriccion-resolver-'.$restriccion->id;
                            $opciones = match ($restriccion->situacion) {
                                'propuesta' => ['confirmada' => __('calificaciones.sanciones.decision_confirmar_restriccion'), 'rechazada' => __('calificaciones.sanciones.decision_rechazar_restriccion')],
                                'vigente' => ['levantada' => __('calificaciones.sanciones.decision_levantar_restriccion')],
                                default => [],
                            };
                        @endphp
                        <div class="ag-index-table__row" role="row">
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">{{ __('calificaciones.sanciones.cuenta', ['id' => $restriccion->cuenta_usuario_id]) }}</span>
                                <span class="ag-solicitudes__sub">{{ __('calificaciones.sanciones.sujeto_'.$restriccion->sujeto_tipo) }}</span>
                            </span>
                            <span role="cell">
                                {{ __('calificaciones.sanciones.nivel_'.$restriccion->nivel) }} · {{ __('calificaciones.sanciones.puntos', ['puntos' => $restriccion->puntos]) }}
                                <span class="ag-solicitudes__sub">{{ $restriccion->motivo }}</span>
                            </span>
                            <span role="cell">{{ __('calificaciones.sanciones.situacion_'.$restriccion->situacion) }}</span>
                            <span role="cell">{{ $restriccion->apelacion?->texto ?? __('calificaciones.sanciones.sin_apelacion') }}</span>
                            <span role="cell" class="ag-index-table__acciones">
                                @if ($puedeResolver && $opciones !== [])
                                    <form id="{{ $formulario }}" method="POST" action="{{ route('panel.sanciones.restricciones.resolver', $restriccion->id) }}" hidden>
                                        @csrf
                                    </form>
                                    <x-molecules.confirm-modal
                                        :id="'restriccion-resolver-modal-'.$restriccion->id"
                                        :form-id="$formulario"
                                        :title="__('calificaciones.sanciones.resolver_restriccion_titulo')"
                                        :message="__('calificaciones.sanciones.resolver_restriccion_mensaje')"
                                        :confirm-label="__('calificaciones.sanciones.resolver')"
                                        tone="neutral"
                                    >
                                        <x-atoms.select
                                            name="decision"
                                            :id="'restriccion-decision-'.$restriccion->id"
                                            :form="$formulario"
                                            :label="__('calificaciones.sanciones.decision_etiqueta')"
                                            :options="$opciones"
                                            required
                                        />
                                        <x-atoms.textarea
                                            name="motivo"
                                            :id="'restriccion-motivo-'.$restriccion->id"
                                            :form="$formulario"
                                            :label="__('calificaciones.panel.motivo_etiqueta')"
                                            :help="__('calificaciones.panel.motivo_ayuda')"
                                            :rows="3"
                                            required
                                        />
                                    </x-molecules.confirm-modal>
                                    <x-organisms.row-actions>
                                        <x-slot:transiciones>
                                            <x-molecules.row-action kind="transicion" tone="neutral" :modal="'restriccion-resolver-modal-'.$restriccion->id" icon="shield" :label="__('calificaciones.sanciones.resolver')" />
                                        </x-slot:transiciones>
                                    </x-organisms.row-actions>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
