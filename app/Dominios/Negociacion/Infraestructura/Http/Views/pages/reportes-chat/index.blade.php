{{--
    Page: reportes-chat/index (GET /panel/reportes-chat, panel.reportes-chat.index)
    Cola de reportes del chat (ADR 0047, puntos 15 a 17): arquetipo Listado, §6.2 de
    docs/diseno/guia_pantalla_panel.md — cabecera → toolbar → tabla → paginación.
    Lo abierto va primero, el más viejo antes (soporte responde en 24 horas hábiles).
    La fila no muestra el contenido reportado: se lee en la ficha, y queda constancia.

    Datos esperados (ver ReportesDelChatController::index()): la cáscara de
    CascaraPanel, más:
    - $reportes (LengthAwarePaginator<Reporte>).
    - $nombres (array<int, string>) nombre de la cuenta por id.
    - $filtros (array{q: ?string, estado: ?string}) y $estadosFiltro (list<string>).

    Gateada por `negociacion.reporte.ver`, verificado server-side en el controlador.
--}}
<x-templates.panel-shell :title="__('negociacion.panel.reportes.titulo')" :tema="$tema">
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
        :vista-actual="__('negociacion.panel.reportes.titulo')"
    >
        <div class="ag-solicitudes">
            <x-organisms.page-header
                :title="__('negociacion.panel.reportes.titulo')"
                :subtitle="__('negociacion.panel.reportes.subtitulo')"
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
                $filtrosPanelActivos = collect([$filtros['estado'] ?? null, $filtros['reportante_por'] ?? null])->filter(fn ($valor) => $valor !== null && $valor !== '')->count();
                $opcionesEstado = collect($estadosFiltro)->mapWithKeys(fn ($opcion) => [$opcion => __('negociacion.panel.reportes.estado.'.$opcion)])->all();
                $opcionesReportantePor = collect($reportantePorFiltro)->mapWithKeys(fn ($opcion) => [$opcion => __('negociacion.panel.reportes.filtro_reportante_por_opcion.'.$opcion)])->all();
            @endphp

            @if ($hayFiltrosActivos || $reportes->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.reportes-chat.index')"
                        :active-count="$filtrosPanelActivos"
                    >
                        <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                        <x-atoms.select
                            name="estado"
                            id="filtro-estado"
                            :label="__('negociacion.panel.reportes.filtro_estado')"
                            :options="$opcionesEstado"
                            :value="$filtros['estado']"
                            :placeholder="__('negociacion.panel.reportes.filtro_todos')"
                        />
                        <x-atoms.select
                            name="reportante_por"
                            id="filtro-reportante-por"
                            :label="__('negociacion.panel.reportes.filtro_reportante_por')"
                            :options="$opcionesReportantePor"
                            :value="$filtros['reportante_por']"
                            :placeholder="__('negociacion.panel.reportes.filtro_todos')"
                        />
                    </x-organisms.filter-panel>

                    <x-molecules.table-search
                        :action="route('panel.reportes-chat.index')"
                        :value="$filtros['q']"
                        :placeholder="__('negociacion.panel.reportes.buscador_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                    />
                </div>
            @endif

            @if ($reportes->isEmpty())
                @if ($hayFiltrosActivos)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('negociacion.panel.reportes.filtro_vacio_titulo')"
                        :detail="__('negociacion.panel.reportes.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="flag"
                        :title="__('negociacion.panel.reportes.vacio_titulo')"
                        :detail="__('negociacion.panel.reportes.vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="3rem minmax(0, 1.2fr) minmax(0, 1.2fr) minmax(0, 1fr) minmax(0, 0.9fr) minmax(0, 0.9fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                        <span role="columnheader">{{ __('negociacion.panel.reportes.col_objeto') }}</span>
                        <span role="columnheader">{{ __('negociacion.panel.reportes.col_reportante') }}</span>
                        <span role="columnheader">{{ __('negociacion.panel.reportes.col_motivo') }}</span>
                        <span role="columnheader">{{ __('negociacion.panel.reportes.col_fecha') }}</span>
                        <span role="columnheader">{{ __('negociacion.panel.reportes.col_estado') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($reportes as $reporte)
                        <div class="ag-index-table__row" role="row">
                            <span role="cell" class="ag-index-table__indice">
                                {{ ($reportes->currentPage() - 1) * $reportes->perPage() + $loop->iteration }}
                            </span>
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">{{ __('negociacion.panel.reportes.objeto.'.$reporte->objeto->value) }}</span>
                                <span class="ag-solicitudes__sub">{{ __('negociacion.panel.reportes.de_servicio', ['solicitud' => $reporte->solicitud_id]) }}</span>
                            </span>
                            <span role="cell">
                                {{ $nombres[$reporte->reportante_usuario_id] ?? '—' }}
                                <span class="ag-solicitudes__sub">{{ __('negociacion.panel.reportes.rol.'.$reporte->reportante_rol) }}</span>
                            </span>
                            <span role="cell">{{ __('negociacion.panel.reportes.motivo.'.$reporte->motivo->value) }}</span>
                            <span role="cell">{{ $reporte->created_at->format('d/m/Y H:i') }}</span>
                            <span role="cell">
                                <x-atoms.badge :variant="$reporte->estaAbierto() ? 'warning' : 'success'">{{ __('negociacion.panel.reportes.estado.'.$reporte->estado->value) }}</x-atoms.badge>
                                @if ($reporte->resolucion !== null)
                                    <span class="ag-solicitudes__sub">{{ __('negociacion.panel.reportes.resolucion.'.$reporte->resolucion->value) }}</span>
                                @endif
                            </span>
                            <span role="cell" class="ag-index-table__acciones">
                                <x-organisms.row-actions>
                                    <x-slot:ver>
                                        <x-molecules.row-action kind="ver" :href="route('panel.reportes-chat.show', $reporte->id)" icon="visibility" :label="__('negociacion.panel.reportes.ver')" />
                                    </x-slot:ver>
                                </x-organisms.row-actions>
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$reportes" :aria-label="__('negociacion.panel.reportes.paginacion_aria')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
