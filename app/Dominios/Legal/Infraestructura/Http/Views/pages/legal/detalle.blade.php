{{--
    Page: legal/detalle (GET /panel/organizacion/legal/{documento}, panel.organizacion.legal.show)
    Un documento legal: su versión vigente, el historial de versiones publicadas y el editor
    de su borrador (ADR 0099 punto 7).

    Datos esperados (ver LegalController::show()): la cáscara de CascaraPanel, más
    - $clave (string), $documento (LegDocumento), $vigente (?LegVersion), $borrador (?LegVersion),
      $historial (Collection<LegVersion>), $puedeEditar (bool), $formulario (FormularioLegal::aFormulario()).

    El editor es por secciones (FormularioLegal): título, título de la pestaña, introducción y
    una lista de secciones que se agregan, quitan y reordenan (resources/js/pages/editor-legal.js,
    que clona el <template> de abajo). Los condicionales de una sección viajan ocultos y vuelven
    intactos. Publicar fija la versión para siempre; un error se corrige guardando un borrador
    nuevo después de publicar.

    Se llama "detalle" y no "show" a propósito: no es una ficha de detalle del arquetipo
    CRUD (`docs/diseno/guia_pantalla_panel.md`, `tests/Unit/PanelHomogeneoTest.php`) —
    mezcla lectura (vigente, historial) y edición (borrador) de una forma que no calza con
    form-layout/stat-card/boton-volver; de llamarse "show.blade.php" el test de homogeneidad
    exigiría ese molde. Si en una iteración futura se separa en una ficha real + un
    formulario real, conviene volver a los nombres del arquetipo.
--}}
<x-templates.panel-shell :title="__('legal.panel.documentos.'.$clave)" :tema="$tema">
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
        :vista-actual="__('legal.panel.documentos.'.$clave)"
    >
        <div class="ag-legal">
            <x-organisms.page-header
                :title="__('legal.panel.documentos.'.$clave)"
                :subtitle="__('legal.panel.subtitulo_detalle')"
            >
                <x-slot:actions>
                    <x-atoms.button :href="route('panel.organizacion.legal.index')" variant="outline" icon="arrow_back">
                        {{ __('legal.panel.volver') }}
                    </x-atoms.button>
                </x-slot:actions>
            </x-organisms.page-header>

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            @if ($errors->any())
                <x-molecules.alert-strip variant="danger" icon="error">
                    {{ $errors->first() }}
                </x-molecules.alert-strip>
            @endif

            <x-molecules.form-section :title="__('legal.panel.seccion_vigente')">
                @if ($vigente)
                    <p>
                        <x-atoms.badge variant="success">{{ $vigente->version }}</x-atoms.badge>
                        {{ __('legal.panel.vigente_desde', ['fecha' => $vigente->vigente_desde?->translatedFormat('j \d\e F \d\e Y')]) }}
                    </p>
                @else
                    <p>{{ __('legal.panel.sin_publicar_detalle') }}</p>
                @endif
            </x-molecules.form-section>

            @if ($historial->count() > 1)
                <x-molecules.form-section :title="__('legal.panel.seccion_historial')">
                    <ul class="ag-lista-simple">
                        @foreach ($historial as $version)
                            <li>
                                <x-atoms.badge variant="neutral">{{ $version->version }}</x-atoms.badge>
                                {{ __('legal.panel.vigente_desde', ['fecha' => $version->vigente_desde?->translatedFormat('j \d\e F \d\e Y')]) }}
                            </li>
                        @endforeach
                    </ul>
                </x-molecules.form-section>
            @endif

            <x-molecules.form-section :title="__('legal.panel.seccion_borrador')">
                @if ($puedeEditar)
                    @php($seccionesDelFormulario = old('secciones', $formulario['secciones']))
                    <form method="POST" action="{{ route('panel.organizacion.legal.borrador.store', $clave) }}" class="ag-editor-legal" data-ag-editor-legal data-confirmar-quitar="{{ __('legal.panel.editor.confirmar_quitar') }}">
                        @csrf
                        <x-atoms.input
                            name="titulo"
                            :label="__('legal.panel.editor.titulo')"
                            :value="old('titulo', $formulario['titulo'])"
                            :error="$errors->first('titulo')"
                            required
                        />
                        <x-atoms.input
                            name="titulo_pestana"
                            :label="__('legal.panel.editor.titulo_pestana')"
                            :help="__('legal.panel.editor.titulo_pestana_ayuda')"
                            :value="old('titulo_pestana', $formulario['titulo_pestana'])"
                            :error="$errors->first('titulo_pestana')"
                        />
                        <x-atoms.textarea
                            name="introduccion"
                            :label="__('legal.panel.editor.introduccion')"
                            :help="__('legal.panel.editor.parrafos_ayuda')"
                            :value="old('introduccion', $formulario['introduccion'])"
                            :error="$errors->first('introduccion')"
                            :rows="4"
                        />

                        <div class="ag-editor-legal__secciones">
                            <p class="ag-editor-legal__titulo-lista">{{ __('legal.panel.editor.secciones') }}</p>
                            <p class="ag-editor-legal__nota">{{ __('legal.panel.editor.secciones_ayuda') }}</p>
                            <div class="ag-editor-legal__lista" data-editor-legal-lista>
                                @foreach ($seccionesDelFormulario as $indice => $campos)
                                    @include('legal::pages.legal._seccion', ['indice' => $indice, 'campos' => $campos, 'errores' => $errors])
                                @endforeach
                            </div>
                            <template data-editor-legal-plantilla>
                                @include('legal::pages.legal._seccion', ['indice' => '__INDICE__', 'campos' => [], 'errores' => $errors])
                            </template>
                            <x-atoms.button variant="outline" icon="add" data-editor-legal-accion="agregar">
                                {{ __('legal.panel.editor.agregar_seccion') }}
                            </x-atoms.button>
                        </div>

                        <x-atoms.button type="submit" variant="primary" icon="save">
                            {{ __('legal.panel.guardar_borrador') }}
                        </x-atoms.button>
                    </form>

                    @if ($borrador)
                        <form method="POST" action="{{ route('panel.organizacion.legal.publicar', ['documento' => $clave, 'version' => $borrador->id]) }}" class="ag-espacio-arriba">
                            @csrf
                            <x-atoms.button type="submit" variant="success-outline" icon="publish">
                                {{ __('legal.panel.publicar', ['version' => $borrador->version]) }}
                            </x-atoms.button>
                        </form>
                    @endif
                @else
                    <p>{{ __('legal.panel.sin_permiso_editar') }}</p>
                @endif
            </x-molecules.form-section>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
