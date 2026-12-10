{{--
    Page: inicio/mapa (GET /panel/inicio/mapa, panel.inicio.mapa.index) — Inicio › Mapas (ADR 0080, reemplaza el mapa
    de la 0069). Mapa general a pantalla completa bajo el header: solicitudes (píldora, relleno por estado, anillo del
    cliente) y propiedades (pin, color del cliente). Google Maps (híbrido) si hay llave en Configuración › Mapas; si no,
    Leaflet + Esri con un aviso. Los datos llegan de `GET /panel/inicio/mapa/datos` y los dibuja
    `resources/js/organisms/inicio-mapa.js`, que recibe TODO el texto por `data-textos` (el JS no traduce).

    Datos esperados (InicioMapaController::index()): la cáscara de CascaraPanel, `$proveedor` ('google'|'leaflet'),
    `$googleMapsApiKey` (solo con Google), `$estados` (list<EstadoSolicitud>) y `$puedeConfigurar` (bool).
--}}
@php
    $textos = [
        'cargando' => __('solicitudes.mapa.cargando'),
        'error_carga' => __('solicitudes.mapa.error_carga'),
        'error_google' => __('solicitudes.mapa.error_google'),
        'truncado' => __('solicitudes.mapa.truncado', ['limite' => number_format(\App\Dominios\Solicitudes\Infraestructura\Http\Controllers\Web\InicioMapaController::LIMITE, 0, ',', '.')]),
        'zoom_mas' => __('solicitudes.mapa.zoom_mas'),
        'zoom_menos' => __('solicitudes.mapa.zoom_menos'),
        'vista_mapa' => __('solicitudes.mapa.vista_mapa'),
        'vista_satelite' => __('solicitudes.mapa.vista_satelite'),
        'pantalla_completa' => __('solicitudes.mapa.pantalla_completa'),
        'salir_pantalla_completa' => __('solicitudes.mapa.salir_pantalla_completa'),
        'popup_cliente' => __('solicitudes.mapa.popup_cliente'),
        'popup_cultivo' => __('solicitudes.mapa.popup_cultivo'),
        'popup_hectareas' => __('solicitudes.mapa.popup_hectareas'),
        'popup_precio' => __('solicitudes.mapa.popup_precio'),
        'popup_precio_ha' => __('solicitudes.mapa.popup_precio_ha'),
        'popup_estado' => __('solicitudes.mapa.popup_estado'),
        'popup_propiedad' => __('solicitudes.mapa.popup_propiedad'),
        'popup_ubicacion' => __('solicitudes.mapa.popup_ubicacion'),
        'popup_fecha_limite' => __('solicitudes.mapa.popup_fecha_limite'),
        'popup_solicitudes' => __('solicitudes.mapa.popup_solicitudes'),
        'popup_ver_solicitud' => __('solicitudes.mapa.popup_ver_solicitud'),
        'popup_ver_cliente' => __('solicitudes.mapa.popup_ver_cliente'),
        'popup_propiedad_titulo' => __('solicitudes.mapa.popup_propiedad_titulo'),
    ];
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
        :sin-margen="true"
    >
        <div
            class="ag-inicio-mapa"
            data-ag-inicio-mapa
            data-proveedor="{{ $proveedor }}"
            @if ($googleMapsApiKey) data-google-key="{{ $googleMapsApiKey }}" @endif
            data-url-datos="{{ route('panel.inicio.mapa.datos') }}"
            data-textos="{{ json_encode($textos) }}"
        >
            <div class="ag-inicio-mapa__lienzo" data-ag-mapa-lienzo role="application" aria-label="{{ __('solicitudes.mapa.lienzo_etiqueta') }}"></div>

            <p class="ag-inicio-mapa__estado" data-ag-mapa-estado role="status" aria-live="polite">{{ __('solicitudes.mapa.cargando') }}</p>

            @if ($proveedor === 'leaflet')
                <p class="ag-inicio-mapa__aviso" role="note">
                    {{ __('solicitudes.mapa.sin_llave') }}
                    @if ($puedeConfigurar)
                        <a href="{{ route('panel.configuracion.index') }}">{{ __('solicitudes.mapa.sin_llave_enlace') }}</a>.
                    @else
                        {{ __('solicitudes.mapa.sin_llave_enlace') }}.
                    @endif
                </p>
            @endif

            <div class="ag-inicio-mapa__controles" role="group" aria-label="{{ __('solicitudes.mapa.lienzo_etiqueta') }}">
                <button type="button" class="ag-inicio-mapa__boton" data-ag-mapa-zoom="1" aria-label="{{ __('solicitudes.mapa.zoom_mas') }}" title="{{ __('solicitudes.mapa.zoom_mas') }}">+</button>
                <button type="button" class="ag-inicio-mapa__boton" data-ag-mapa-zoom="-1" aria-label="{{ __('solicitudes.mapa.zoom_menos') }}" title="{{ __('solicitudes.mapa.zoom_menos') }}">&minus;</button>
                <button type="button" class="ag-inicio-mapa__boton ag-inicio-mapa__boton--texto" data-ag-mapa-vista title="{{ __('solicitudes.mapa.vista_mapa') }}">{{ __('solicitudes.mapa.vista_mapa') }}</button>
                <button type="button" class="ag-inicio-mapa__boton ag-inicio-mapa__boton--texto" data-ag-mapa-pantalla title="{{ __('solicitudes.mapa.pantalla_completa') }}">{{ __('solicitudes.mapa.pantalla_completa') }}</button>
            </div>

            <div class="ag-inicio-mapa__leyenda" role="group" aria-label="{{ __('solicitudes.mapa.leyenda') }}">
                <p class="ag-inicio-mapa__leyenda-titulo">{{ __('solicitudes.mapa.leyenda_estado') }}</p>
                <ul class="ag-inicio-mapa__leyenda-lista">
                    @foreach ($estados as $estado)
                        <li><span class="ag-mapa-muestra ag-mapa-tono--{{ $estado->tonoDelMapa() }}" aria-hidden="true"></span>{{ __('solicitudes.estado.'.$estado->value) }}</li>
                    @endforeach
                </ul>
                <p class="ag-inicio-mapa__leyenda-nota">
                    <span class="ag-mapa-muestra ag-mapa-muestra--propiedad" aria-hidden="true"></span>{{ __('solicitudes.mapa.leyenda_propiedad') }}
                    &middot; {{ __('solicitudes.mapa.leyenda_cliente') }}
                </p>
            </div>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
