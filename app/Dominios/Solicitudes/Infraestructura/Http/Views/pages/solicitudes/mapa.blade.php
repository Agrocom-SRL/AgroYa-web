{{--
    Page: solicitudes/mapa (GET /panel/mapa, panel.mapa.index)
    Mapa de las solicitudes publicadas (ADR 0069): un punto por solicitud en el centroide de su terreno, de un color por
    grupo de estado, con filtros en un panel lateral y «Buscar en esta área». Los puntos llegan de
    `GET /panel/mapa/datos` (GeoJSON) y los dibuja `resources/js/organisms/mapa-solicitudes.js`, que recibe TODO el texto
    por `data-textos` (el JS no traduce).

    Datos esperados (ver MapaController::index()): la cáscara de CascaraPanel, más $catalogo (departamentos con sus
    provincias), $municipios (list<array{clave, nombre}>), $grupos (list<GrupoDelMapa>), $gruposPorDefecto
    (list<string>) y $limite.

    Gateada por `solicitudes.solicitud.ver`, verificado server-side en el controlador. Estilos en
    resources/css/pages/mapa-solicitudes.css.
--}}
@php
    $textos = [
        'cargando' => __('solicitudes.mapa.cargando'),
        'error_carga' => __('solicitudes.mapa.error_carga'),
        'truncado' => __('solicitudes.mapa.truncado', ['limite' => number_format($limite, 0, ',', '.')]),
        'cantidad_cero' => __('solicitudes.mapa.cantidad.cero'),
        'cantidad_una' => __('solicitudes.mapa.cantidad.una'),
        'cantidad_varias' => __('solicitudes.mapa.cantidad.varias'),
        'area_activa' => __('solicitudes.mapa.area_activa'),
        'filtro_todas' => __('solicitudes.mapa.filtro_todas'),
        'popup_cliente' => __('solicitudes.mapa.popup_cliente'),
        'popup_ubicacion' => __('solicitudes.mapa.popup_ubicacion'),
        'popup_estado' => __('solicitudes.mapa.popup_estado'),
        'popup_hectareas' => __('solicitudes.mapa.popup_hectareas'),
        'popup_fecha' => __('solicitudes.mapa.popup_fecha'),
        'popup_ver_solicitud' => __('solicitudes.mapa.popup_ver_solicitud'),
        'popup_google_maps' => __('solicitudes.mapa.popup_google_maps'),
    ];
    $opcionesDepartamento = collect($catalogo)->mapWithKeys(fn ($d) => [$d['codigo'] => $d['nombre']])->all();
    $opcionesMunicipio = collect($municipios)->mapWithKeys(fn ($m) => [$m['clave'] => $m['nombre']])->all();
@endphp
<x-templates.panel-shell :title="__('solicitudes.mapa.titulo')" :tema="$tema">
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
        :vista-actual="__('solicitudes.mapa.titulo')"
    >
        <div class="ag-mapa-solicitudes-pagina">
            <x-organisms.page-header
                :title="__('solicitudes.mapa.titulo')"
                :subtitle="__('solicitudes.mapa.subtitulo')"
            />

            <div
                class="ag-mapa-solicitudes"
                data-ag-mapa-solicitudes
                data-url-datos="{{ route('panel.mapa.datos') }}"
                data-catalogo="{{ json_encode($catalogo) }}"
                data-textos="{{ json_encode($textos) }}"
            >
                <form class="ag-mapa-solicitudes__filtros" data-ag-mapa-filtros novalidate aria-label="{{ __('solicitudes.mapa.filtros_titulo') }}">
                    <h2 class="ag-mapa-solicitudes__titulo">{{ __('solicitudes.mapa.filtros_titulo') }}</h2>

                    <fieldset class="ag-mapa-solicitudes__grupos">
                        <legend class="ag-mapa-solicitudes__etiqueta">{{ __('solicitudes.mapa.filtro_estados') }}</legend>
                        @foreach ($grupos as $grupo)
                            <div class="ag-mapa-solicitudes__grupo">
                                <span class="ag-mapa-solicitudes__muestra ag-mapa-solicitudes__muestra--{{ $grupo->value }}" aria-hidden="true"></span>
                                <x-atoms.checkbox
                                    name="grupos[]"
                                    :id="'mapa-grupo-'.$grupo->value"
                                    :value="$grupo->value"
                                    :label="__('solicitudes.mapa.grupo.'.$grupo->value)"
                                    :checked="in_array($grupo->value, $gruposPorDefecto, true)"
                                />
                            </div>
                        @endforeach
                    </fieldset>

                    <x-atoms.select
                        name="departamento_codigo"
                        id="mapa-departamento"
                        :label="__('solicitudes.mapa.filtro_departamento')"
                        :options="$opcionesDepartamento"
                        :placeholder="__('solicitudes.mapa.filtro_todos')"
                    />
                    <x-atoms.select
                        name="provincia_codigo"
                        id="mapa-provincia"
                        :label="__('solicitudes.mapa.filtro_provincia')"
                        :options="[]"
                        :placeholder="__('solicitudes.mapa.filtro_todas')"
                    />
                    <x-atoms.select
                        name="municipio"
                        id="mapa-municipio"
                        :label="__('solicitudes.mapa.filtro_municipio')"
                        :options="$opcionesMunicipio"
                        :placeholder="__('solicitudes.mapa.filtro_todos')"
                    />
                    <x-atoms.date name="desde" id="mapa-desde" :label="__('solicitudes.mapa.filtro_desde')" />
                    <x-atoms.date name="hasta" id="mapa-hasta" :label="__('solicitudes.mapa.filtro_hasta')" />

                    <x-atoms.button type="button" variant="outline" icon="filter_alt_off" data-ag-mapa-limpiar>
                        {{ __('solicitudes.mapa.limpiar') }}
                    </x-atoms.button>
                </form>

                <section class="ag-mapa-solicitudes__mapa" aria-label="{{ __('solicitudes.mapa.lienzo_etiqueta') }}">
                    <div class="ag-mapa-solicitudes__barra">
                        <p class="ag-mapa-solicitudes__estado" data-ag-mapa-estado role="status" aria-live="polite"></p>
                        <x-atoms.button type="button" variant="primary" icon="search" data-ag-mapa-buscar-area>
                            {{ __('solicitudes.mapa.buscar_area') }}
                        </x-atoms.button>
                        <x-atoms.button type="button" variant="outline" icon="close" data-ag-mapa-quitar-area hidden>
                            {{ __('solicitudes.mapa.quitar_area') }}
                        </x-atoms.button>
                    </div>
                    <div class="ag-mapa-solicitudes__aviso" data-ag-mapa-aviso role="status" hidden></div>
                    <div class="ag-mapa-solicitudes__lienzo" data-ag-mapa-lienzo role="application" aria-label="{{ __('solicitudes.mapa.lienzo_etiqueta') }}"></div>
                    <ul class="ag-mapa-solicitudes__leyenda" aria-label="{{ __('solicitudes.mapa.leyenda') }}">
                        @foreach ($grupos as $grupo)
                            <li class="ag-mapa-solicitudes__leyenda-item">
                                <span class="ag-mapa-solicitudes__muestra ag-mapa-solicitudes__muestra--{{ $grupo->value }}" aria-hidden="true"></span>
                                {{ __('solicitudes.mapa.grupo.'.$grupo->value) }}
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
