{{--
    Page: usuarios/index (GET /panel/calificaciones/usuarios). Quiénes piden que alguien mire su cuenta (ADR 0111):
    resumen por tramos que filtra y la lista de mayor a menor riesgo. No decide nada.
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
        <div class="ag-solicitudes ag-conducta">
            <x-organisms.page-header :title="__('calificaciones.panel.titulo')" />

            <x-molecules.tabs :items="$pestanas" class="ag-conducta__pestanas" />

            <p class="ag-conducta__explica">{{ __('indicadores.subtitulo') }}</p>

            <x-organisms.semaforo-resumen :resumen="$resumen" :filtros="$filtros" />

            <div class="ag-table-toolbar">
                <x-organisms.filter-panel
                    :action="route('panel.calificaciones.usuarios')"
                    :active-count="count(array_filter([$filtros['ver'], $filtros['nivel'], $filtros['tipo'], $filtros['orden']]))"
                    :clear-url="route('panel.calificaciones.usuarios', array_filter(['q' => $filtros['q']]))"
                >
                    <input type="hidden" name="q" value="{{ $filtros['q'] }}">
                    <x-atoms.select
                        name="ver"
                        id="filtro-ver"
                        :label="__('indicadores.filtro_mostrar')"
                        :options="['todas' => __('indicadores.ver_todas'), 'cerradas' => __('indicadores.ver_cerradas')] + ($puedeVetar ? ['vetos' => __('indicadores.ver_vetos')] : [])"
                        :value="$vetos !== null ? 'vetos' : $filtros['ver']"
                        :placeholder="__('indicadores.ver_atencion')"
                    />
                    <x-atoms.select
                        name="nivel"
                        id="filtro-nivel"
                        :label="__('indicadores.col_nivel')"
                        :options="$opcionesNivel"
                        :value="$filtros['nivel']"
                        :placeholder="__('solicitudes.panel.filtro_todos')"
                    />
                    <x-atoms.select
                        name="tipo"
                        id="filtro-tipo"
                        :label="__('indicadores.col_tipo')"
                        :options="$opcionesTipo"
                        :value="$filtros['tipo']"
                        :placeholder="__('solicitudes.panel.filtro_todos')"
                    />
                    <x-atoms.select
                        name="orden"
                        id="filtro-orden"
                        :label="__('indicadores.filtro_orden')"
                        :options="['recientes' => __('indicadores.orden_recientes'), 'antiguos' => __('indicadores.orden_antiguos')]"
                        :value="$filtros['orden']"
                        :placeholder="__('indicadores.orden_riesgo')"
                    />
                </x-organisms.filter-panel>
                <x-molecules.table-search
                    :action="route('panel.calificaciones.usuarios')"
                    :value="$filtros['q']"
                    :placeholder="__('indicadores.buscar')"
                    :clear-label="__('ui.tabla.buscador_limpiar')"
                    :preserve="['tipo' => $filtros['tipo'], 'nivel' => $filtros['nivel'], 'ver' => $filtros['ver'], 'orden' => $filtros['orden']]"
                />
            </div>

            @if ($vetos !== null)
                @include('indicadores::pages.usuarios._vetos')
            @else
            @if ($cuentas->isEmpty())
                <x-molecules.empty-state icon="task_alt" :title="__('indicadores.lista_vacia_titulo')" :detail="__('indicadores.lista_vacia_detalle')" />
            @else
                <x-molecules.index-table columns="3rem minmax(0, 1.4fr) minmax(0, 1.2fr) minmax(0, 1.6fr) minmax(0, 0.8fr) var(--ag-row-actions-width)">
                    <x-slot:head>
                        <span role="columnheader" class="ag-index-table__indice">{{ __('ui.tabla.col_indice') }}</span>
                        <span role="columnheader">{{ __('indicadores.col_cuenta') }}</span>
                        <span role="columnheader">{{ __('indicadores.col_nivel') }}</span>
                        <span role="columnheader">{{ __('indicadores.col_que_paso') }}</span>
                        <span role="columnheader">{{ __('indicadores.col_actividad') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($cuentas as $cuenta)
                        @php
                            $hechos = \App\Dominios\Indicadores\Aplicacion\Indicadores::visibles((array) json_decode($cuenta->hechos ?? '[]', true), $puede);
                            $partes = collect($hechos['visibles'])->take(2)
                                ->map(fn (array $h): string => __('indicadores.cuenta_hecho.'.$h['tipo']).' ('.trans_choice('indicadores.puntos', $h['puntos']).')');
                            if (count($hechos['visibles']) > 2) {
                                $partes->push(__('indicadores.y_mas', ['cantidad' => count($hechos['visibles']) - 2]));
                            }
                            if ($hechos['ocultos'] > 0) {
                                $partes->push(trans_choice('indicadores.ocultos', $hechos['ocultos']));
                            }
                            if ($cuenta->nivel === 'vetado') {
                                $partes->prepend(__('indicadores.vetada'));
                            }
                            $destino = \Illuminate\Support\Uri::of(route('panel.calificaciones.usuarios.show', $cuenta->usuario_id))->withQuery([
                                'volver_a' => request()->fullUrlWithQuery(['volver_a' => null, 'volver_texto' => null, 'volver_p' => null]),
                                'volver_texto' => __('indicadores.pestanas.usuarios'),
                                'volver_p' => \App\Dominios\Compartido\Infraestructura\Http\Middleware\RecordarOrigenNavegacion::profundidad(),
                            ])->value();
                        @endphp
                        <div class="ag-index-table__row" role="row">
                            <span role="cell" class="ag-index-table__indice">{{ ($cuentas->currentPage() - 1) * $cuentas->perPage() + $loop->iteration }}</span>
                            <span role="cell">
                                <span class="ag-solicitudes__nombre">{{ $fichas[$cuenta->usuario_id]['nombre'] ?? '#'.$cuenta->usuario_id }}</span>
                                <span class="ag-solicitudes__sub">{{ __('indicadores.tipo.'.$cuenta->tipo) }}</span>
                            </span>
                            <span role="cell"><x-atoms.semaforo-punto :nivel="$cuenta->nivel" />
                                @if ($cuenta->suspendida)
                                    <x-atoms.badge variant="neutral">{{ __('indicadores.suspendida') }}</x-atoms.badge>
                                @endif
                            </span>
                            <span role="cell">{{ $partes->isEmpty() ? __('indicadores.sin_hechos_corto') : $partes->implode(' · ') }}</span>
                            <span role="cell">{{ $cuenta->ultima_actividad_en ? \Illuminate\Support\Carbon::parse($cuenta->ultima_actividad_en)->timezone('America/La_Paz')->format('d/m/Y') : __('indicadores.sin_ultima_actividad_corto') }}</span>
                            <span role="cell" class="ag-index-table__acciones">
                                <x-organisms.row-actions>
                                    <x-slot:ver>
                                        <x-molecules.row-action kind="ver" :href="$destino" icon="visibility" :label="__('indicadores.ver_cuenta')" />
                                    </x-slot:ver>
                                </x-organisms.row-actions>
                            </span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$cuentas" :aria-label="__('indicadores.paginacion')" />
            @endif
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
