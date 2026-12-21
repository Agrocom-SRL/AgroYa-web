{{--
    Page: legal/index (GET /panel/organizacion/legal, panel.organizacion.legal.index)
    Listado de los cinco documentos legales y de ayuda versionados (ADR 0099 punto 7):
    términos, privacidad, eliminación de cuenta, preguntas frecuentes y soporte.

    Datos esperados (ver LegalController::index()): la cáscara de CascaraPanel, más
    - $documentos (Collection<array{documento: LegDocumento, vigente: ?LegVersion, borrador: ?LegVersion, historial: Collection}>).
    - $puedeEditar (bool): si el actor tiene `seguridad.legal.editar`.

    Editor intencionalmente simple en esta primera versión (un campo de contenido en JSON, sin un
    constructor de secciones por campo) — ver `detalle.blade.php` y el README del PR para el detalle.
--}}
<x-templates.panel-shell :title="__('legal.panel.titulo')" :tema="$tema">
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
        :vista-actual="__('legal.panel.titulo')"
    >
        <div class="ag-legal">
            <x-organisms.page-header
                :title="__('legal.panel.titulo')"
                :subtitle="__('legal.panel.subtitulo')"
            />

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            <x-molecules.index-table columns="minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1fr) var(--ag-row-actions-width)">
                <x-slot:head>
                    <span role="columnheader">{{ __('legal.panel.col_documento') }}</span>
                    <span role="columnheader">{{ __('legal.panel.col_vigente') }}</span>
                    <span role="columnheader">{{ __('legal.panel.col_vigente_desde') }}</span>
                    <span role="columnheader">{{ __('legal.panel.col_borrador') }}</span>
                    <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                </x-slot:head>

                @foreach ($documentos as $fila)
                    <div class="ag-index-table__row" role="row">
                        <span role="cell">{{ __('legal.panel.documentos.'.$fila['documento']->clave) }}</span>
                        <span role="cell">
                            @if ($fila['vigente'])
                                <x-atoms.badge variant="success">{{ $fila['vigente']->version }}</x-atoms.badge>
                            @else
                                <x-atoms.badge variant="neutral">{{ __('legal.panel.sin_publicar') }}</x-atoms.badge>
                            @endif
                        </span>
                        <span role="cell">{{ $fila['vigente']?->vigente_desde?->translatedFormat('j \d\e F \d\e Y') ?? '—' }}</span>
                        <span role="cell">
                            @if ($fila['borrador'])
                                <x-atoms.badge variant="warning">{{ $fila['borrador']->version }}</x-atoms.badge>
                            @else
                                —
                            @endif
                        </span>
                        <span role="cell" class="ag-index-table__acciones">
                            <x-organisms.row-actions>
                                <x-slot:ver>
                                    <x-molecules.row-action
                                        kind="ver"
                                        :label="__('legal.panel.ver')"
                                        icon="visibility"
                                        :href="route('panel.organizacion.legal.show', $fila['documento']->clave)"
                                    />
                                </x-slot:ver>
                            </x-organisms.row-actions>
                        </span>
                    </div>
                @endforeach
            </x-molecules.index-table>

            {{-- Catálogo fijo de 5 documentos (ADR 0099 punto 7): nunca vacío en los hechos, pero el arquetipo
                 Listado exige el componente igual — ver panelHomogeneoListadosSinBuscador() para el buscador, que
                 este listado no necesita (no hay nada que buscar ni filtrar). --}}
            @if ($documentos->isEmpty())
                <x-molecules.empty-state icon="gavel" :title="__('legal.panel.vacio_titulo')" :detail="__('legal.panel.vacio_detalle')" />
            @endif
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
