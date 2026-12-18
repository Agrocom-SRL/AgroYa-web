{{--
    Page: solicitudes-cambio-datos/index (GET /panel/verificacion/cambios-de-datos, panel.verificacion.cambios-de-datos.index)
    Cola de las solicitudes de cambio de datos personales (ADR 0088, segundo paso): arquetipo Listado, §6.2 de
    docs/diseno/guia_pantalla_panel.md — cabecera → toolbar → tabla → paginación. Lo pendiente va primero, el más
    viejo antes.

    Datos esperados (ver SolicitudesCambioDatosController::index()): la cáscara de CascaraPanel, más:
    - $solicitudes (LengthAwarePaginator<SecSolicitudCambioDatos>, con `usuario`).
    - $filtros (array{q: ?string, estado: ?string}) y $estadosFiltro (list<string>).

    Gateada por `seguridad.solicitud_datos.ver`, verificado server-side en el controlador.
--}}
<x-templates.panel-shell :title="__('seguridad.solicitudes_datos.titulo')" :tema="$tema">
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
        :vista-actual="__('seguridad.solicitudes_datos.titulo')"
    >
        <div class="ag-solicitudes">
            <x-organisms.page-header
                :title="__('seguridad.solicitudes_datos.titulo')"
                :subtitle="__('seguridad.solicitudes_datos.subtitulo')"
            />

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
                $hayFiltrosActivos = collect($filtros)->contains(fn ($valor) => $valor !== null && $valor !== '');
                $opcionesEstado = collect($estadosFiltro)->mapWithKeys(fn ($opcion) => [$opcion => __('seguridad.solicitudes_datos.estado.'.$opcion)])->all();
            @endphp

            @if ($hayFiltrosActivos || $solicitudes->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.verificacion.cambios-de-datos.index')"
                        :active-count="$filtros['estado'] !== null ? 1 : 0"
                    >
                        <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                        <x-atoms.select
                            name="estado"
                            id="filtro-estado"
                            :label="__('seguridad.solicitudes_datos.filtro_estado')"
                            :options="$opcionesEstado"
                            :value="$filtros['estado']"
                            :placeholder="__('seguridad.solicitudes_datos.filtro_todos')"
                        />
                    </x-organisms.filter-panel>

                    <x-molecules.table-search
                        :action="route('panel.verificacion.cambios-de-datos.index')"
                        :value="$filtros['q']"
                        :placeholder="__('seguridad.solicitudes_datos.buscador_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                    />
                </div>
            @endif

            @if ($solicitudes->isEmpty())
                @if ($hayFiltrosActivos)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('seguridad.solicitudes_datos.filtro_vacio_titulo')"
                        :detail="__('seguridad.solicitudes_datos.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="manage_accounts"
                        :title="__('seguridad.solicitudes_datos.vacio_titulo')"
                        :detail="__('seguridad.solicitudes_datos.vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="3rem minmax(0, 1.4fr) minmax(0, 0.8fr) minmax(0, 1.2fr) minmax(0, 0.9fr) minmax(0, 0.9fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                        <span role="columnheader">{{ __('seguridad.solicitudes_datos.col_persona') }}</span>
                        <span role="columnheader">{{ __('seguridad.solicitudes_datos.col_cuenta') }}</span>
                        <span role="columnheader">{{ __('seguridad.solicitudes_datos.col_campos') }}</span>
                        <span role="columnheader">{{ __('seguridad.solicitudes_datos.col_fecha') }}</span>
                        <span role="columnheader">{{ __('seguridad.solicitudes_datos.col_estado') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($solicitudes as $solicitud)
                        <div class="ag-index-table__row" role="row">
                            <span role="cell" class="ag-index-table__indice">
                                {{ ($solicitudes->currentPage() - 1) * $solicitudes->perPage() + $loop->iteration }}
                            </span>
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">{{ $solicitud->usuario?->name ?? '—' }}</span>
                            </span>
                            <span role="cell">{{ $solicitud->usuario !== null ? __('seguridad.solicitudes_datos.cuenta.'.$solicitud->usuario->tipo_cuenta->value) : '—' }}</span>
                            <span role="cell">
                                {{ collect(array_keys($solicitud->datos_propuestos))->map(fn ($campo) => __('seguridad.solicitudes_datos.campo.'.$campo))->implode(', ') }}
                            </span>
                            <span role="cell">{{ $solicitud->created_at?->format('d/m/Y H:i') }}</span>
                            <span role="cell">
                                <x-atoms.badge :variant="match ($solicitud->estado->value) { 'pendiente' => 'warning', 'aprobada' => 'success', default => 'danger' }">{{ __('seguridad.solicitudes_datos.estado.'.$solicitud->estado->value) }}</x-atoms.badge>
                            </span>
                            <span role="cell" class="ag-index-table__acciones">
                                <x-organisms.row-actions>
                                    <x-slot:ver>
                                        <x-molecules.row-action kind="ver" :href="route('panel.verificacion.cambios-de-datos.show', $solicitud->id)" icon="visibility" :label="__('seguridad.solicitudes_datos.ver')" />
                                    </x-slot:ver>
                                </x-organisms.row-actions>
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$solicitudes" :aria-label="__('seguridad.solicitudes_datos.paginacion_aria')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
