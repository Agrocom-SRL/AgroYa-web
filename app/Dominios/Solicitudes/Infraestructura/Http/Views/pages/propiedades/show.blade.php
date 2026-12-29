{{--
    Page: propiedades/show (GET /panel/cuentas/propiedades/{terreno}, panel.cuentas.propiedades.show)
    Ficha de solo lectura de una propiedad (terreno) de un cliente — arquetipo Detalle (§6.4 de
    docs/diseno/guia_pantalla_panel.md): los datos del terreno, su punto en el mapa, el cliente
    dueño, las fotos que subió desde la app y las solicitudes publicadas sobre esa propiedad.
    La propiedad se registra y se corrige desde la app, no desde el panel: no hay ninguna acción
    de edición ni de aprobación acá, y no hay control de duplicados por cercanía.

    Datos esperados (ver PropiedadesController::show()): la cáscara de CascaraPanel, más
    $terreno (con `cliente` y `fotos`), $ubicacion (nombres del catálogo, centroide, geometría y
    enlace de Google Maps), $solicitudes (hasta 15, de la más reciente), $totalSolicitudes,
    $puedeVerCliente y $puedeVerSolicitudes.

    Gateada por `solicitudes.propiedad.ver`, verificado server-side en el controlador.
--}}
<x-templates.panel-shell :title="$terreno->nombre" :tema="$tema">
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
        :vista-actual="$terreno->nombre"
    >
        <div class="ag-detalle">
            <x-molecules.rastro-navegacion />

            <x-organisms.page-header
                :title="$terreno->nombre"
                :subtitle="__('solicitudes.propiedades.detalle_subtitulo', ['cliente' => $terreno->cliente->razon_social ?? '—'])"
            >
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.cuentas.propiedades.index')" :label="__('solicitudes.propiedades.volver')" />
                </x-slot:actions>
            </x-organisms.page-header>

            <div class="ag-detalle__kpis">
                <x-molecules.stat-card :label="__('solicitudes.propiedades.col_hectareas')" icon="landscape" :value="$terreno->hectareas !== null ? number_format((float) $terreno->hectareas, 2, ',', '.') : '—'" state="distintivo-1" />
                <x-molecules.stat-card :label="__('solicitudes.propiedades.col_fotos')" icon="photo_library" :value="(string) $terreno->fotos->count()" state="info" />
                <x-molecules.stat-card :label="__('solicitudes.propiedades.kpi_solicitudes')" icon="request_quote" :value="(string) $totalSolicitudes" state="success" />
            </div>

            <x-molecules.form-layout>
                @if ($terreno->cliente)
                    <x-molecules.form-section accent="primary-2" :title="__('solicitudes.relaciones.cliente')">
                        <div class="ag-form-section__field--full ag-relaciones">
                            <x-molecules.tarjeta-relacion
                                :tipo="__('solicitudes.relaciones.cliente')"
                                :nombre="$terreno->cliente->razon_social"
                                :detalle="$terreno->cliente->telefono"
                                :foto="$fotoCliente ? url($fotoCliente) : null"
                                icono="person"
                                :href="$puedeVerCliente ? route('panel.cuentas.clientes.show', $terreno->cliente) : null"
                                :origen="$terreno->nombre"
                            />
                        </div>
                    </x-molecules.form-section>
                @endif

                <x-molecules.form-section accent="primary-2" :title="__('solicitudes.propiedades.seccion_terreno')" :count="trans_choice('solicitudes.panel.campos_contador', 7, ['cantidad' => 7])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.propiedades.campo_nombre') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $terreno->nombre }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.propiedades.campo_cultivo') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $terreno->cultivo ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_municipio') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ubicacion['municipio'] ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_provincia') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ubicacion['provincia'] ?? '—' }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.panel.campo_departamento') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $ubicacion['departamento'] ?? '—' }}</p>
                    </div>
                    <div class="ag-form-section__field--full">
                        <x-molecules.mapa-punto
                            :latitud="$ubicacion['latitud']"
                            :longitud="$ubicacion['longitud']"
                            :geometria="$ubicacion['geometria']"
                            :enlace="$ubicacion['enlace']"
                            :label="__('solicitudes.panel.mapa_etiqueta')"
                            :link-label="__('solicitudes.panel.ver_en_google_maps')"
                            :empty-text="__('solicitudes.panel.mapa_sin_punto')"
                        />
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.propiedades.campo_acceso') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $terreno->referencias_acceso ?? '—' }}@if ($terreno->acceso_dificil) · {{ __('solicitudes.propiedades.acceso_dificil') }}@endif</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('solicitudes.propiedades.campo_colindantes') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $terreno->colindantes_sensibles ?? '—' }}</p>
                    </div>
                </x-molecules.form-section>

                <x-molecules.form-section accent="success" :title="__('solicitudes.propiedades.seccion_fotos')" :count="(string) $terreno->fotos->count()">
                    <div class="ag-form-section__field--full">
                        @if ($terreno->fotos->isEmpty())
                            <p class="ag-detalle__campo-valor">{{ __('solicitudes.propiedades.fotos_vacio') }}</p>
                        @else
                            <div class="ag-galeria">
                            @foreach ($terreno->fotos as $foto)
                                <a href="{{ route('panel.cuentas.propiedades.foto', $foto) }}" target="_blank" rel="noopener">
                                    <img src="{{ route('panel.cuentas.propiedades.foto', ['foto' => $foto->id, 'variante' => 'miniatura']) }}" width="96" height="96" loading="lazy" decoding="async" alt="{{ $foto->descripcion ?? __('solicitudes.propiedades.seccion_fotos') }}">
                                </a>
                            @endforeach
                            </div>
                        @endif
                    </div>
                </x-molecules.form-section>

                <x-molecules.form-section accent="info" :title="__('solicitudes.propiedades.seccion_solicitudes')" :count="(string) $totalSolicitudes">
                    <div class="ag-form-section__field--full">
                        @if ($solicitudes->isEmpty())
                            <p class="ag-detalle__campo-valor">{{ __('solicitudes.propiedades.solicitudes_vacio') }}</p>
                        @else
                            <div class="ag-relaciones">
                                @foreach ($solicitudes as $solicitud)
                                    <x-molecules.tarjeta-relacion
                                        :tipo="__('solicitudes.relaciones.solicitud')"
                                        :nombre="__('solicitudes.panel.detalle_titulo', ['id' => $solicitud->id])"
                                        :detalle="number_format((float) $solicitud->hectareas_solicitadas, 2, ',', '.').' ha'"
                                        icono="request_quote"
                                        :estado="__('solicitudes.estado.'.$solicitud->estado->value)"
                                        :tono="$solicitud->estado->tono()"
                                        :href="$puedeVerSolicitudes ? route('panel.solicitudes.show', $solicitud) : null"
                                        :origen="$terreno->nombre"
                                    />
                                @endforeach
                                @if ($totalSolicitudes > $solicitudes->count())
                                    <x-molecules.tarjeta-relacion
                                        :tipo="__('solicitudes.relaciones.listado')"
                                        :nombre="__('solicitudes.relaciones.ver_todas', ['total' => $totalSolicitudes])"
                                        icono="list"
                                        :href="$puedeVerSolicitudes ? route('panel.solicitudes.index', ['propiedad' => $terreno->id]) : null"
                                        :origen="$terreno->nombre"
                                    />
                                @endif
                            </div>
                        @endif
                    </div>
                </x-molecules.form-section>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
