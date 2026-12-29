{{--
    Page: propiedades/index (GET /panel/cuentas/propiedades, panel.cuentas.propiedades.index)
    Cuentas › Propiedades (ADR 0096, F7): arquetipo Listado, §6.2 de
    docs/diseno/guia_pantalla_panel.md — cabecera → toolbar → tabla → paginación. Los terrenos
    que los clientes registran desde la app, de solo lectura: la propiedad se registra y se
    corrige desde la app, no desde el panel, y no hay control de duplicados por cercanía.

    Datos esperados (ver PropiedadesController::index()): la cáscara de CascaraPanel, más
    $propiedades (LengthAwarePaginator<Terreno> con `cliente` y el conteo de `fotos`),
    $filtros (array{q, departamento, provincia, cliente}), $departamentosFiltro y
    $provinciasFiltro (código => nombre) y $clienteFiltro (?Cliente, cuando llega `?cliente=`
    desde la ficha de un cliente).

    Gateada por `solicitudes.propiedad.ver`, verificado server-side.
--}}
@php
    // Si se llegó saltando (hay pasos apilados), abrir una fila apila también este listado.
    $conPaso = fn (string $destino): string => session('navegacion_pila') ? \Illuminate\Support\Uri::of($destino)->withQuery([
        'volver_a' => request()->fullUrlWithQuery(['volver_a' => null, 'volver_texto' => null, 'volver_p' => null]),
        'volver_texto' => __('solicitudes.propiedades.titulo'),
        'volver_p' => \App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion::profundidad(),
    ])->value() : $destino;
@endphp
<x-templates.panel-shell :title="__('solicitudes.propiedades.titulo')" :tema="$tema">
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
        :vista-actual="__('solicitudes.propiedades.titulo')"
    >
        <div class="ag-solicitudes">
            <x-molecules.rastro-navegacion />

            <x-organisms.page-header
                :title="__('solicitudes.propiedades.titulo')"
                :subtitle="__('solicitudes.propiedades.subtitulo')"
            >
                @if ($puedeCrear || session('navegacion_pila'))
                    <x-slot:actions>
                        @if (session('navegacion_pila'))
                            <x-molecules.boton-volver :href="route('panel.cuentas.propiedades.index')" :label="__('ui.navegacion.volver')" />
                        @endif
                        @if ($puedeCrear)
                            <x-atoms.button :href="route('panel.cuentas.propiedades.create')" variant="primary" icon="add">{{ __('solicitudes.propiedades.registrar_boton') }}</x-atoms.button>
                        @endif
                    </x-slot:actions>
                @endif
            </x-organisms.page-header>

            @if ($clienteFiltro)
                <x-molecules.alert-strip variant="info" icon="filter_alt" class="ag-alert-strip--filtro">
                    <x-slot:action>
                        <a href="{{ route('panel.cuentas.propiedades.index') }}">{{ __('solicitudes.propiedades.filtro_cliente_quitar') }}</a>
                    </x-slot:action>
                    {{ __('solicitudes.propiedades.filtro_cliente_titulo', ['cliente' => $clienteFiltro->razon_social]) }}
                </x-molecules.alert-strip>
            @endif

            @php
                $hayFiltrosActivos = collect([$filtros['q'], $filtros['departamento'], $filtros['provincia']])->contains(fn ($valor) => $valor !== null && $valor !== '');
                $filtrosPanelActivos = collect([$filtros['departamento'], $filtros['provincia']])->filter(fn ($valor) => $valor !== null && $valor !== '')->count();
            @endphp

            @if ($hayFiltrosActivos || $propiedades->isNotEmpty())
                <div class="ag-table-toolbar">
                    <x-organisms.filter-panel
                        :action="route('panel.cuentas.propiedades.index')"
                        :active-count="$filtrosPanelActivos"
                    >
                        <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                        @if ($filtros['cliente'])
                            <input type="hidden" name="cliente" value="{{ $filtros['cliente'] }}">
                        @endif
                        <x-atoms.select
                            name="departamento"
                            id="filtro-departamento"
                            :label="__('solicitudes.propiedades.filtro_departamento')"
                            :options="$departamentosFiltro"
                            :value="$filtros['departamento']"
                            :placeholder="__('solicitudes.panel.filtro_todos')"
                        />
                        <x-atoms.select
                            name="provincia"
                            id="filtro-provincia"
                            :label="__('solicitudes.propiedades.filtro_provincia')"
                            :options="$provinciasFiltro"
                            :value="$filtros['provincia']"
                            :placeholder="__('solicitudes.panel.filtro_todos')"
                            :disabled="$filtros['departamento'] === null"
                            :help="$filtros['departamento'] === null ? __('solicitudes.propiedades.filtro_provincia_ayuda') : null"
                        />
                    </x-organisms.filter-panel>

                    <x-molecules.table-search
                        :action="route('panel.cuentas.propiedades.index')"
                        :value="$filtros['q']"
                        :preserve="['cliente' => $filtros['cliente']]"
                        :placeholder="__('solicitudes.propiedades.buscar_placeholder')"
                        :clear-label="__('ui.tabla.buscador_limpiar')"
                    />
                </div>
            @endif

            @if ($propiedades->isEmpty())
                @if ($hayFiltrosActivos)
                    <x-molecules.empty-state
                        icon="search_off"
                        :title="__('solicitudes.propiedades.filtro_vacio_titulo')"
                        :detail="__('solicitudes.propiedades.filtro_vacio_detalle')"
                    />
                @else
                    <x-molecules.empty-state
                        icon="landscape"
                        :title="__('solicitudes.propiedades.vacio_titulo')"
                        :detail="__('solicitudes.propiedades.vacio_detalle')"
                    />
                @endif
            @else
                <x-molecules.index-table columns="3rem minmax(0, 1.6fr) minmax(0, 1.2fr) minmax(0, 1.2fr) minmax(0, 0.7fr) minmax(0, 0.6fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                        <span role="columnheader">{{ __('solicitudes.propiedades.col_propiedad') }}</span>
                        <span role="columnheader">{{ __('solicitudes.propiedades.col_cliente') }}</span>
                        <span role="columnheader">{{ __('solicitudes.propiedades.col_ubicacion') }}</span>
                        <span role="columnheader">{{ __('solicitudes.propiedades.col_hectareas') }}</span>
                        <span role="columnheader">{{ __('solicitudes.propiedades.col_fotos') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($propiedades as $propiedad)
                        <div class="ag-index-table__row" role="row">
                            <span role="cell" class="ag-index-table__indice">
                                {{ ($propiedades->currentPage() - 1) * $propiedades->perPage() + $loop->iteration }}
                            </span>
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">{{ $propiedad->nombre }}</span>
                                @if ($propiedad->cultivo)
                                    <span class="ag-solicitudes__sub">{{ $propiedad->cultivo }}</span>
                                @endif
                            </span>
                            <span role="cell">{{ $propiedad->cliente->razon_social ?? '—' }}</span>
                            <span role="cell">{{ $ubicacionDeFila($propiedad) }}</span>
                            <span role="cell" class="ag-solicitudes__cifra">{{ $propiedad->hectareas !== null ? number_format((float) $propiedad->hectareas, 2, ',', '.') : '—' }}</span>
                            <span role="cell" class="ag-solicitudes__cifra">{{ $propiedad->fotos_count }}</span>
                            <span role="cell" class="ag-index-table__acciones">
                                <x-organisms.row-actions>
                                    <x-slot:ver>
                                        <x-molecules.row-action kind="ver" :href="$conPaso(route('panel.cuentas.propiedades.show', $propiedad))" icon="visibility" :label="__('solicitudes.propiedades.ver')" />
                                    </x-slot:ver>
                                </x-organisms.row-actions>
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$propiedades" :aria-label="__('solicitudes.propiedades.paginacion_aria')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
