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

            <x-molecules.tabs variant="segmented" :items="[
                ['id' => 'atencion', 'label' => __('indicadores.ver_atencion'), 'url' => route('panel.calificaciones.usuarios'), 'active' => $vetos === null && ! $filtros['todas'] && ! $filtros['cerradas'] && $filtros['nivel'] === null],
                ['id' => 'todas', 'label' => __('indicadores.ver_todas'), 'url' => route('panel.calificaciones.usuarios', ['ver' => 'todas']), 'active' => $filtros['todas'] && $filtros['nivel'] === null],
                ['id' => 'cerradas', 'label' => __('indicadores.ver_cerradas'), 'url' => route('panel.calificaciones.usuarios', ['ver' => 'cerradas']), 'active' => $filtros['cerradas'] && $filtros['nivel'] === null],
                ...($puedeVetar ? [['id' => 'vetos', 'label' => __('indicadores.ver_vetos'), 'url' => route('panel.calificaciones.usuarios', ['ver' => 'vetos']), 'active' => $vetos !== null]] : []),
            ]" />

            @if ($vetos !== null)
                @include('indicadores::pages.usuarios._vetos')
            @else
            <div class="ag-table-toolbar">
                <x-molecules.table-search
                    :action="route('panel.calificaciones.usuarios')"
                    :value="$filtros['q']"
                    :placeholder="__('indicadores.buscar')"
                    :clear-label="__('ui.tabla.buscador_limpiar')"
                    :preserve="['tipo' => $filtros['tipo'], 'nivel' => $filtros['nivel'], 'ver' => $filtros['todas'] ? 'todas' : ($filtros['cerradas'] ? 'cerradas' : null)]"
                />
            </div>

            @if ($filtros['nivel'] !== null)
                <p>{{ __('indicadores.filtrado_por', ['nivel' => __('indicadores.nivel.'.$filtros['nivel'])]) }}{{ $filtros['tipo'] === null ? '' : ' · '.__('indicadores.tipo.'.$filtros['tipo']) }}</p>
            @endif

            @if ($cuentas->isEmpty())
                <x-molecules.empty-state icon="task_alt" :title="__('indicadores.lista_vacia_titulo')" :detail="__('indicadores.lista_vacia_detalle')" />
            @else
                <x-molecules.index-table columns="minmax(0, 1.4fr) minmax(0, 1.2fr) minmax(0, 0.7fr) minmax(0, 1.8fr) minmax(0, 0.8fr)">
                    <x-slot:head>
                        <span role="columnheader">{{ __('indicadores.col_cuenta') }}</span>
                        <span role="columnheader">{{ __('indicadores.col_nivel') }}</span>
                        <span role="columnheader">{{ __('indicadores.col_tipo') }}</span>
                        <span role="columnheader">{{ __('indicadores.col_que_paso') }}</span>
                        <span role="columnheader">{{ __('indicadores.col_actividad') }}</span>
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
                            <span role="cell"><a class="ag-conducta__enlace" href="{{ $destino }}">{{ $fichas[$cuenta->usuario_id]['nombre'] ?? '#'.$cuenta->usuario_id }}</a></span>
                            <span role="cell"><x-atoms.semaforo-punto :nivel="$cuenta->nivel" />
                                @if ($cuenta->suspendida)
                                    <x-atoms.badge variant="neutral">{{ __('indicadores.suspendida') }}</x-atoms.badge>
                                @endif
                            </span>
                            <span role="cell">{{ __('indicadores.tipo.'.$cuenta->tipo) }}</span>
                            <span role="cell">{{ $partes->isEmpty() ? __('indicadores.sin_hechos_corto') : $partes->implode(' · ') }}</span>
                            <span role="cell">{{ $cuenta->ultima_actividad_en ? \Illuminate\Support\Carbon::parse($cuenta->ultima_actividad_en)->timezone('America/La_Paz')->format('d/m/Y') : __('indicadores.sin_ultima_actividad_corto') }}</span>
                        </div>
                    @endforeach
                </x-molecules.index-table>

                <x-molecules.pagination :paginator="$cuentas" :aria-label="__('indicadores.paginacion')" />
            @endif
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
