{{--
    Page: legal/detalle (GET /panel/organizacion/legal/{documento}, panel.organizacion.legal.show)
    Un documento legal: su versión vigente, el historial de versiones publicadas y el editor
    de su borrador (ADR 0099 punto 7).

    Datos esperados (ver LegalController::show()): la cáscara de CascaraPanel, más
    - $clave (string), $documento (LegDocumento), $vigente (?LegVersion), $borrador (?LegVersion),
      $historial (Collection<LegVersion>), $puedeEditar (bool), $formulario (FormularioLegal::aFormulario()).

    El editor es visual (resources/js/pages/editor-legal.js): el formulario por campos de abajo es lo
    que se envía y lo que queda sin JavaScript; el script lo oculta, dibuja el documento encima y solo
    reescribe el campo que la persona toca. Los condicionales viajan ocultos y vuelven intactos.
    Publicar fija la versión para siempre.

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

            @php
                $fecha = fn ($version) => $version->vigente_desde?->translatedFormat('j \d\e F \d\e Y');
                $textos = trans('legal.panel.visual');
                $valoresCondicionales = array_filter([
                    'jurisdiccion' => $datosEmpresa['jurisdiccion'] ?? config('legal.empresa.jurisdiccion'),
                    'correo' => $datosEmpresa['correo'] ?? null,
                    'telefono' => $datosEmpresa['telefono'] ?? null,
                ], fn ($valor) => is_string($valor) && trim($valor) !== '');
            @endphp
            <div class="ag-legal__cuerpo">
                <aside class="ag-legal__lateral">
                    <x-molecules.form-section :title="__('legal.panel.seccion_vigente')">
                        @if ($vigente)
                            <p class="ag-legal__version">
                                <x-atoms.badge variant="success">{{ $vigente->version }}</x-atoms.badge>
                                <a href="{{ route('panel.organizacion.legal.versiones.show', ['documento' => $clave, 'version' => $vigente->id]) }}" target="_blank" rel="noopener">{{ __('legal.panel.vigente_desde', ['fecha' => $fecha($vigente)]) }}</a>
                            </p>
                        @else
                            <p>{{ __('legal.panel.sin_publicar_detalle') }}</p>
                        @endif
                        @if ($historial->count() > 1)
                            <details class="ag-legal__historial">
                                <summary>{{ __('legal.panel.seccion_historial') }}</summary>
                                <ul>
                                    @foreach ($historial as $version)
                                        <li class="ag-legal__version">
                                            <x-atoms.badge variant="neutral">{{ $version->version }}</x-atoms.badge>
                                            <a href="{{ route('panel.organizacion.legal.versiones.show', ['documento' => $clave, 'version' => $version->id]) }}" target="_blank" rel="noopener">{{ __('legal.panel.vigente_desde', ['fecha' => $fecha($version)]) }}</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </x-molecules.form-section>
                </aside>

                <div class="ag-legal__principal">
                    @if ($puedeEditar)
                        @php($seccionesDelFormulario = old('secciones', $formulario['secciones']))
                        <div class="ag-legal__barra" data-editor-legal-barra>
                            <p class="ag-legal__estado" data-editor-legal-estado role="status">{{ $borrador ? __('legal.panel.visual.borrador_guardado_en', ['version' => $borrador->version]) : __('legal.panel.visual.sin_borrador') }}</p>
                            <div class="ag-legal__botones">
                                <x-atoms.button variant="neutral-outline" icon="undo" class="ag-legal__solo-js" data-editor-legal-atras disabled :aria-label="__('legal.panel.visual.deshacer')" :title="__('legal.panel.visual.deshacer')" />
                                <x-atoms.button variant="neutral-outline" icon="redo" class="ag-legal__solo-js" data-editor-legal-adelante disabled :aria-label="__('legal.panel.visual.rehacer')" :title="__('legal.panel.visual.rehacer')" />
                                <x-atoms.button type="submit" variant="primary" icon="save" form="ag-editor-legal-form">{{ __('legal.panel.guardar_borrador') }}</x-atoms.button>
                                <x-atoms.button variant="outline" icon="visibility" class="ag-legal__solo-js" data-editor-legal-previa>{{ __('legal.panel.visual.vista_previa') }}</x-atoms.button>
                                @if ($borrador)
                                    <x-atoms.button variant="success-outline" icon="publish" class="ag-legal__solo-js" data-editor-legal-publicar>{{ __('legal.panel.publicar', ['version' => $borrador->version]) }}</x-atoms.button>
                                @endif
                            </div>
                            <div class="ag-legal__deshacer" data-editor-legal-deshacer hidden>
                                <span></span>
                                <x-atoms.button variant="neutral-outline" size="sm" icon="undo">{{ __('legal.panel.visual.deshacer') }}</x-atoms.button>
                            </div>
                        </div>
                        <p class="ag-editor-legal__nota ag-editor-legal__nota--error" data-editor-legal-sesion role="alert" hidden>
                            <span data-sesion-texto>{{ __('legal.panel.visual.sesion_vencida') }}</span>
                            <a href="{{ route('login.form') }}" target="_blank" rel="noopener">{{ __('legal.panel.visual.ingresar') }}</a>
                        </p>
                        <p class="ag-visualmente-oculto" aria-live="polite" data-editor-legal-anuncio></p>
                        <noscript><p class="ag-editor-legal__nota">{{ __('legal.panel.visual.sin_js') }}</p></noscript>

                        <form
                            id="ag-editor-legal-form"
                            method="POST"
                            action="{{ route('panel.organizacion.legal.borrador.store', $clave) }}"
                            class="ag-editor-legal"
                            data-ag-editor-legal
                            data-url-sesion="{{ route('panel.organizacion.legal.sesion', $clave) }}"
                            data-url-ingresar="{{ route('login.form') }}"
                            data-url-previa="{{ route('panel.organizacion.legal.vista-previa', $clave) }}"
                            data-sin-guardar="{{ $errors->any() ? '1' : '0' }}"
                            data-textos="{{ json_encode($textos) }}"
                            data-marcas="{{ json_encode($marcas) }}"
                            data-valores="{{ json_encode((object) $valoresCondicionales) }}"
                        >
                            @csrf
                            {{-- Tras un error de validación se conserva la huella de lo abierto; tras un conflicto, la actual. --}}
                            <input type="hidden" name="huella" value="{{ session('conflicto') ? $huella : old('huella', $huella) }}">
                            <p class="ag-editor-legal__nota ag-legal__solo-js">{{ __('legal.panel.visual.ayuda') }}</p>
                            <div class="ag-editor-legal__hoja">
                                <div class="ag-editor-legal__campo" data-campo="titulo" data-error="{{ $errors->first('titulo') }}">
                                    <x-atoms.input name="titulo" :label="__('legal.panel.editor.titulo')" :value="old('titulo', $formulario['titulo'])" :error="$errors->first('titulo')" required />
                                </div>
                                <div class="ag-editor-legal__campo" data-campo="introduccion" data-error="{{ $errors->first('introduccion') }}">
                                    <x-atoms.textarea name="introduccion" :label="__('legal.panel.editor.introduccion')" :help="__('legal.panel.editor.parrafos_ayuda')" :value="old('introduccion', $formulario['introduccion'])" :error="$errors->first('introduccion')" :rows="4" />
                                </div>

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
                                @if (in_array($clave, ['terminos', 'privacidad'], true))
                                    <p class="ag-editor-legal__nota">{{ __('legal.panel.visual.contacto_automatico') }}</p>
                                @endif
                            </div>
                            <x-atoms.input name="titulo_pestana" :label="__('legal.panel.editor.titulo_pestana')" :help="__('legal.panel.editor.titulo_pestana_ayuda')" :value="old('titulo_pestana', $formulario['titulo_pestana'])" :error="$errors->first('titulo_pestana')" />
                        </form>

                        <dialog class="ag-legal__dialogo ag-legal__dialogo--previa" data-editor-legal-dialogo-previa aria-label="{{ __('legal.panel.visual.vista_previa') }}">
                            <div class="ag-legal__botones">
                                <x-atoms.button variant="neutral-outline" size="sm" icon="smartphone" data-ancho="telefono" aria-pressed="false">{{ __('legal.panel.visual.telefono') }}</x-atoms.button>
                                <x-atoms.button variant="neutral-outline" size="sm" icon="computer" data-ancho="escritorio" aria-pressed="true">{{ __('legal.panel.visual.escritorio') }}</x-atoms.button>
                                <x-atoms.button variant="outline" size="sm" icon="close" data-cerrar>{{ __('legal.panel.visual.cerrar') }}</x-atoms.button>
                            </div>
                            <p class="ag-editor-legal__nota ag-editor-legal__nota--error" data-previa-error role="alert" hidden></p>
                            <div class="ag-legal__marco"><iframe title="{{ __('legal.panel.visual.vista_previa') }}"></iframe></div>
                        </dialog>

                        @if ($borrador)
                            <dialog class="ag-legal__dialogo" data-editor-legal-dialogo-publicar aria-labelledby="ag-legal-publicar-titulo">
                                <h2 id="ag-legal-publicar-titulo">{{ __('legal.panel.publicar', ['version' => $borrador->version]) }}</h2>
                                <p>{{ __('legal.panel.visual.publicar_fija') }}</p>
                                <p>{{ in_array($clave, ['terminos', 'privacidad'], true) ? __('legal.panel.visual.publicar_aceptacion') : __('legal.panel.visual.publicar_sin_aceptacion') }}</p>
                                <div class="ag-legal__cambios" data-publicar-cambios>
                                    <h3>{{ __('legal.panel.visual.cambios_titulo') }}</h3>
                                    <ul>
                                        @if ($cambios['cabecera'])
                                            <li>{{ __('legal.panel.visual.cambios_cabecera') }}</li>
                                        @endif
                                        @foreach (['agregadas', 'quitadas', 'modificadas'] as $grupo)
                                            @foreach ($cambios[$grupo] as $titulo)
                                                <li>{{ __('legal.panel.visual.cambios_'.$grupo, ['titulo' => strtr($titulo, $marcas)]) }}</li>
                                            @endforeach
                                        @endforeach
                                        @if ($cambios['orden'])
                                            <li>{{ __('legal.panel.visual.cambios_orden') }}</li>
                                        @endif
                                        @foreach ($cambios['marcadores'] as $marcador => $veces)
                                            <li class="ag-editor-legal__nota--error">{{ __('legal.panel.visual.cambios_marcador', ['dato' => ($marcas[$marcador] ?? '') ?: ltrim($marcador, ':'), 'veces' => $veces]) }}</li>
                                        @endforeach
                                        @if (! $cambios['cabecera'] && ! $cambios['orden'] && $cambios['agregadas'] === [] && $cambios['quitadas'] === [] && $cambios['modificadas'] === [] && $cambios['marcadores'] === [])
                                            <li>{{ __('legal.panel.visual.cambios_ninguno') }}</li>
                                        @endif
                                    </ul>
                                </div>
                                <p class="ag-editor-legal__nota ag-editor-legal__nota--error" data-publicar-pendiente hidden>{{ __('legal.panel.visual.publicar_pendiente') }}</p>
                                <form method="POST" action="{{ route('panel.organizacion.legal.publicar', ['documento' => $clave, 'version' => $borrador->id]) }}" class="ag-legal__botones">
                                    @csrf
                                    <input type="hidden" name="huella" value="{{ $huella }}">
                                    <x-atoms.button type="submit" variant="primary" icon="publish" data-publicar-confirmar>{{ __('legal.panel.visual.confirmar_publicar') }}</x-atoms.button>
                                    <x-atoms.button variant="neutral-outline" data-cerrar>{{ __('legal.panel.visual.cancelar') }}</x-atoms.button>
                                </form>
                            </dialog>
                            <noscript>
                                <form method="POST" action="{{ route('panel.organizacion.legal.publicar', ['documento' => $clave, 'version' => $borrador->id]) }}">
                                    @csrf
                                    <input type="hidden" name="huella" value="{{ $huella }}">
                                    <x-atoms.button type="submit" variant="success-outline" icon="publish">{{ __('legal.panel.publicar', ['version' => $borrador->version]) }}</x-atoms.button>
                                </form>
                            </noscript>
                        @endif
                    @else
                        <p>{{ __('legal.panel.sin_permiso_editar') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
