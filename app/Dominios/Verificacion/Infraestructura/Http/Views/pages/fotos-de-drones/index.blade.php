{{--
    Page: fotos-de-drones/index (GET /panel/verificacion/fotos-de-drones, panel.verificacion.fotos-de-drones.index)
    Cola de las fotos de todos los drones (ADR 0096, F2b; ADR 0091): cabecera → toolbar → cuadrícula → paginación. Las fotos en
    revisión van primero, la más vieja antes. Cada bloque abre el modal de revisión (aprobar, o rechazar con motivo) y desde
    ahí la ficha del dron; nunca se actúa sobre la miniatura.

    Datos esperados (ver FotosDeDronController::index()): la cáscara de CascaraPanel, más:
    - $fotos (LengthAwarePaginator<FotoEnBandeja>) para la paginación.
    - $items (list<array>, ItemDeRevisionDeMedio::aArray()) para la cuadrícula.
    - $filtros (array{q: ?string, estado: ?string}) y $estadosFiltro (list<string>).

    Gateada por `verificacion.foto_dron.ver` (y `verificacion.foto_dron.revisar` para revisar), verificado server-side en
    el controlador (ADR 0096, F4).
--}}
<x-templates.panel-shell :title="__('flota.bandeja_fotos.titulo')" :tema="$tema">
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
        :vista-actual="__('flota.bandeja_fotos.titulo')"
    >
        <div class="ag-solicitudes">
            <x-organisms.page-header
                :title="__('flota.bandeja_fotos.titulo')"
                :subtitle="__('flota.bandeja_fotos.subtitulo')"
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
                $opcionesEstado = collect($estadosFiltro)->mapWithKeys(fn ($opcion) => [$opcion => __('flota.fotos.estado.'.$opcion)])->all();
            @endphp

            @if ($hayFiltrosActivos || $fotos->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.verificacion.fotos-de-drones.index')"
                        :active-count="$filtros['estado'] !== null ? 1 : 0"
                    >
                        <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                        <x-atoms.select
                            name="estado"
                            id="filtro-estado"
                            :label="__('flota.bandeja_fotos.filtro_estado')"
                            :options="$opcionesEstado"
                            :value="$filtros['estado']"
                            :placeholder="__('flota.bandeja_fotos.filtro_todos')"
                        />
                    </x-organisms.filter-panel>

                    <x-molecules.table-search
                        :action="route('panel.verificacion.fotos-de-drones.index')"
                        :value="$filtros['q']"
                        :placeholder="__('flota.bandeja_fotos.buscador_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                    />
                </div>
            @endif

            @if ($fotos->isEmpty())
                @if ($hayFiltrosActivos)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('flota.bandeja_fotos.filtro_vacio_titulo')"
                        :detail="__('flota.bandeja_fotos.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="photo_library"
                        :title="__('flota.bandeja_fotos.vacio_titulo')"
                        :detail="__('flota.bandeja_fotos.vacio_detalle')"
                    />
                @endif
            @else
                <x-organisms.cuadricula-medios id="fotos-de-drones" :items="$items" :label="__('flota.bandeja_fotos.cuadricula_aria')" />

                <x-molecules.pagination :paginator="$fotos" :aria-label="__('flota.bandeja_fotos.paginacion_aria')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
