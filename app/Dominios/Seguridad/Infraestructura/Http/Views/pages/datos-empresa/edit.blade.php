{{--
    Page: datos-empresa/edit (GET /panel/datos-empresa, panel.datos-empresa.index)
    Datos públicos de la empresa que muestran el sitio web, el pie, las páginas
    legales, soporte y eliminación de cuenta. Todo opcional: lo vacío no se
    muestra en el sitio. Arquetipo formulario (guia_pantalla_panel.md §6.3).
--}}
@php
    $secciones = [
        'empresa' => ['razon_social', 'nit', 'direccion', 'ciudad', 'url_publica'],
        'soporte' => ['correo_soporte', 'telefono_soporte', 'whatsapp_soporte'],
        'tiendas' => ['play_cliente_url', 'appstore_cliente_url', 'play_operador_url', 'appstore_operador_url'],
    ];
    $tipos = ['correo_soporte' => 'email', 'url_publica' => 'url', 'play_cliente_url' => 'url', 'appstore_cliente_url' => 'url', 'play_operador_url' => 'url', 'appstore_operador_url' => 'url', 'telefono_soporte' => 'tel', 'whatsapp_soporte' => 'tel'];
    $anchos = ['direccion', 'url_publica'];
@endphp
<x-templates.panel-shell :title="__('datos_empresa.titulo')" :tema="$tema">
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
        :vista-actual="__('datos_empresa.titulo')"
    >
        <div class="ag-configuracion">
            <x-organisms.page-header
                :title="__('datos_empresa.titulo')"
                :subtitle="__('datos_empresa.subtitulo')"
            />

            @if (session('estado'))
                <x-molecules.alert-strip variant="success" icon="check_circle">
                    {{ session('estado') }}
                </x-molecules.alert-strip>
            @endif

            <form class="ag-configuracion__form" method="POST" action="{{ route('panel.datos-empresa.actualizar') }}" novalidate data-ag-datos-empresa>
                @csrf

                <x-molecules.form-layout>
                    @foreach ($secciones as $seccion => $campos)
                        <x-molecules.form-section
                            :title="__('datos_empresa.secciones.'.$seccion)"
                            :count="__('seguridad.organizacion.campos_contador', ['cantidad' => count($campos)])"
                        >
                            @foreach ($campos as $campo)
                                <x-atoms.input
                                    :type="$tipos[$campo] ?? 'text'"
                                    :name="$campo"
                                    :label="__('datos_empresa.campos.'.$campo)"
                                    :value="old($campo, $datos?->{$campo})"
                                    :help="__('datos_empresa.ayudas.'.$campo)"
                                    :error="$errors->first($campo)"
                                    :disabled="! $puedeEditar"
                                    :class="in_array($campo, $anchos, true) ? 'ag-form-section__field--full' : null"
                                />
                            @endforeach
                        </x-molecules.form-section>
                    @endforeach

                    @if ($puedeEditar)
                        <x-organisms.form-actions-bar>
                            <x-slot:actions>
                                <x-atoms.button type="submit" variant="primary">
                                    {{ __('ui.action.save') }}
                                </x-atoms.button>
                            </x-slot:actions>
                        </x-organisms.form-actions-bar>
                    @endif

                    <x-slot:aside>
                        <x-molecules.summary-card
                            :title="__('datos_empresa.aside_titulo')"
                            :items="[
                                ['label' => __('datos_empresa.aside_sitio'), 'value' => route('sitio.inicio')],
                                ['label' => __('datos_empresa.aside_actualizado'), 'value' => $datos?->updated_at?->diffForHumans() ?? __('datos_empresa.aside_nunca')],
                            ]"
                        />
                    </x-slot:aside>
                </x-molecules.form-layout>
            </form>
        </div>
    </x-templates.panel-layout>
</x-templates.panel-shell>
