{{--
    Page: drones/show (GET /panel/cuentas/drones/{dron}, panel.cuentas.drones.show)
    Ficha de revisión de un dron del marketplace — arquetipo Detalle (§6.4 de
    docs/diseno/guia_pantalla_panel.md): cabecera con el estado y las acciones de
    aprobación que el rol activo puede hacer, KPIs (capacidad, ancho de pasada,
    ciclos de batería), los datos con su dueño y operador, las fotos con su
    revisión, los equipos donde trabaja y el historial.

    Datos esperados (ver DronesController::show()): la cáscara de CascaraPanel,
    más $dron, $dueno / $operador (?DatosProveedor), $equipos (Collection<Equipo>),
    $operadores (array<int, string>), $acciones, $itemsFotos (list<array>, ItemsDeRevisionDeFotos), $fotosCompletas (bool: al menos una foto aprobada, ADR 0091), los
    permisos `$puede*` y $lineaDeTiempo.

    Gateada por `flota.dron.ver`, verificado server-side en el controlador;
    cada acción exige además su propio permiso.
--}}
@php
    $nombreDron = trim("{$dron->marca} {$dron->modelo}");
@endphp
<x-templates.panel-shell :title="$nombreDron" :tema="$tema">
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
        :vista-actual="$nombreDron"
    >
        <div class="ag-detalle">
            <x-molecules.rastro-navegacion />

            <x-organisms.page-header
                :title="$nombreDron"
            >
                <x-slot:chip>
                    <x-atoms.badge :variant="$dron->estado->tono()">{{ __('aprobacion.estado.'.$dron->estado->value) }}</x-atoms.badge>
                </x-slot:chip>
                <x-slot:actions>
                    <x-molecules.boton-volver :href="route('panel.cuentas.drones.index')" :label="__('flota.drones.volver')" />
                <x-molecules.cuentas.boton-eliminar-aprobacion :acciones="$acciones" modal-base="dron" />
                </x-slot:actions>
            </x-organisms.page-header>

            <x-organisms.cuentas.maquina-estado-aprobacion :acciones="$acciones" :estado="$dron->estado" modal-base="dron" />

            <x-organisms.cuentas.modales-aprobacion :acciones="$acciones" :estado="$dron->estado" :nombre="$nombreDron" :aprobar-sin-fotos="! $fotosCompletas" :url-resolver="route('panel.cuentas.drones.resolver', $dron)" modal-base="dron" />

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

            @if ($dron->motivo_estado && in_array($dron->estado->value, ['rechazado', 'suspendido', 'baja'], true))
                <x-molecules.alert-strip variant="danger" icon="info">
                    {{ __('proveedores.proveedores.motivo_estado', ['estado' => mb_strtolower(__('aprobacion.estado.'.$dron->estado->value)), 'motivo' => $dron->motivo_estado]) }}
                </x-molecules.alert-strip>
            @endif

            <div class="ag-detalle__kpis">
                <x-molecules.stat-card
                    :label="__('flota.drones.kpi_capacidad')"
                    icon="water_drop"
                    :value="$dron->capacidad_tanque_l"
                    value-suffix="L"
                    state="info"
                />
                <x-molecules.stat-card
                    :label="__('flota.drones.kpi_ciclos')"
                    icon="battery_charging_full"
                    :value="(string) $dron->ciclos_bateria"
                    :foot="__('flota.drones.kpi_ciclos_pie')"
                    state="distintivo-2"
                />
            </div>

            <x-molecules.form-layout>
                <x-molecules.form-section accent="distintivo-1" :title="__('flota.drones.campo_operador')">
                    <div class="ag-form-section__field--full ag-relaciones">
                        <x-molecules.tarjeta-relacion
                            :tipo="__('solicitudes.relaciones.operador')"
                            :nombre="$persona->nombre ?? $operador->razonSocial ?? __('proveedores.sin_dato')"
                            :detalle="$persona !== null && $operador !== null && $operador->razonSocial !== $persona->nombre ? $operador->razonSocial : null"
                            :foto="$fotoPersona ? url($fotoPersona) : null"
                            icono="engineering"
                            :href="$persona !== null && $puedeVerOperador ? route('panel.cuentas.operadores.show', $persona->id) : null"
                            :origen="$nombreDron"
                        />
                    </div>
                </x-molecules.form-section>

                @if ($trabajos !== null)
                    <x-organisms.cuentas.trabajos-del-equipo :trabajos="$trabajos" :total="$totalTrabajos" :filtro="['dron' => $dron->id]" :equipos="$equipos" :origen="$nombreDron" mostrar="nada" :ver-solicitud="true" :ver-propiedad="$puedeVerPropiedades" />
                @endif

                <x-molecules.form-section accent="primary-2" :title="__('flota.drones.seccion_datos')" :count="trans_choice('proveedores.campos_contador', 3, ['cantidad' => 3])">
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('flota.drones.campo_marca') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $dron->marca }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('flota.drones.campo_modelo') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $dron->modelo }}</p>
                    </div>
                    <div class="ag-detalle__campo">
                        <p class="ag-detalle__campo-label">{{ __('flota.drones.campo_aprobado') }}</p>
                        <p class="ag-detalle__campo-valor">{{ $dron->aprobado_en?->format('d/m/Y H:i') ?? __('proveedores.sin_dato') }}</p>
                    </div>
                </x-molecules.form-section>

                <x-molecules.form-section accent="success" :title="__('flota.fotos.seccion')" :count="(string) count($itemsFotos)">
                    <div class="ag-form-section__field--full">
                        <p class="ag-form-section__ayuda">{{ __('flota.fotos.ayuda') }}</p>
                        @if ($fotosCompletas)
                            <x-molecules.alert-strip variant="success" icon="check_circle">{{ __('flota.fotos.completas') }}</x-molecules.alert-strip>
                        @else
                            <x-molecules.alert-strip variant="warning" icon="photo_camera">
                                {{ __('flota.fotos.faltan') }}
                            </x-molecules.alert-strip>
                        @endif

                        @if ($itemsFotos === [])
                            <x-molecules.empty-state icon="photo_camera" :title="__('flota.fotos.vacio_titulo')" :detail="__('flota.fotos.vacio_detalle')" />
                        @else
                            <x-organisms.cuadricula-medios id="fotos-dron" :items="$itemsFotos" :label="__('flota.fotos.seccion')" />
                        @endif
                    </div>

                    <div class="ag-form-section__field--full">
                        <x-organisms.carga-documentos
                            :url="route('panel.cuentas.drones.subir-foto', $dron)"
                            sujetoTipo="dron"
                            :sujetoId="(string)$dron->id"
                            :extensiones="['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif', 'avif']"
                            :maxMb="10"
                            clavesIdioma="flota.fotos.carga"
                            :estaVacio="count($itemsFotos) === 0"
                        />
                    </div>
                </x-molecules.form-section>

                <x-slot:aside>
                    <x-molecules.form-section accent="info" :title="__('proveedores.historial.titulo')" :count="(string) count($lineaDeTiempo)">
                        <div class="ag-form-section__field--full">
                            @if ($lineaDeTiempo === [])
                                <p class="ag-detalle__campo-valor">{{ __('proveedores.historial.vacio') }}</p>
                            @else
                                <x-molecules.timeline :items="$lineaDeTiempo" />
                            @endif
                        </div>
                    </x-molecules.form-section>
                </x-slot:aside>
            </x-molecules.form-layout>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
