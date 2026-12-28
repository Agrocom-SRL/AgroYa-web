{{--
    Pestaña «Cuentas de revisión» (ADR 0097): correos de App Store y Google Play que entran con un código fijo.
    El código se muestra para copiarlo a App Store Connect o a Play Console.
    Variables: $cuentasDeRevision (colección de cuentas), $revisionActivas (boolean).
--}}
<x-molecules.form-section
    :title="__('configuracion.revision.titulo')"
    :count="trans_choice('configuracion.revision.contador', $cuentasDeRevision->count(), ['cantidad' => $cuentasDeRevision->count()])"
>
    <div class="ag-configuracion__interruptor ag-form-section__field--full">
        <p class="ag-configuracion__ayuda">{{ __('configuracion.revision.ayuda') }}</p>
        <form method="POST" action="{{ route('panel.configuracion.revision.interruptor') }}" class="ag-configuracion__switch">
            @csrf
            <input type="hidden" name="activas" value="0">
            <x-atoms.switch
                name="activas"
                value="1"
                :checked="$revisionActivas"
                :label="__('configuracion.revision.activas')"
                onchange="this.form.submit()"
            />
        </form>
    </div>

    <div class="ag-configuracion__revision ag-form-section__field--full">
        <div class="ag-configuracion__reparto">
            @if ($cuentasDeRevision->isEmpty())
                <x-molecules.empty-state
                    icon="mail"
                    :title="__('configuracion.revision.vacio_titulo')"
                    :detail="__('configuracion.revision.vacio_detalle')"
                />
            @else
                {{-- Cabecera y filas son grids separados: solo calzan si ninguna columna se mide por su contenido. --}}
                <x-molecules.index-table
                    columns="minmax(0, 1fr) 5rem 6rem var(--ag-configuracion-acciones-width)"
                    class="ag-configuracion__cuentas"
                >
                    <x-slot:head>
                        <span role="columnheader">{{ __('configuracion.revision.correo') }}</span>
                        <span role="columnheader">{{ __('configuracion.revision.app') }}</span>
                        <span role="columnheader">{{ __('configuracion.revision.codigo') }}</span>
                        <span role="columnheader" class="ag-index-table__acciones-head">{{ __('ui.tabla.col_acciones') }}</span>
                    </x-slot:head>

                    @foreach ($cuentasDeRevision as $cuenta)
                        @php
                            $formIdRegenerar = "revision-regenerar-{$cuenta->id}";
                            $formIdQuitar = "revision-quitar-{$cuenta->id}";
                            $modalIdRegenerar = "revision-regenerar-modal-{$cuenta->id}";
                            $modalIdQuitar = "revision-quitar-modal-{$cuenta->id}";
                        @endphp

                        <div role="row" class="ag-index-table__row">
                            <div role="cell">
                                <span class="ag-configuracion__correo">{{ $cuenta->correo }}</span>
                                <x-atoms.badge variant="success" icon="verified">
                                    {{ __('configuracion.revision.insignia') }}
                                </x-atoms.badge>
                                @if ($cuenta->nota)
                                    <p class="ag-configuracion__nota">{{ $cuenta->nota }}</p>
                                @endif
                            </div>
                            <div role="cell">{{ __('configuracion.revision.app_'.$cuenta->app) }}</div>
                            <div role="cell">
                                <code class="ag-configuracion__codigo">{{ $cuenta->codigo }}</code>
                            </div>
                            <div role="cell" class="ag-index-table__acciones">
                                {{-- Los forms y los modales van FUERA de row-actions: ese organism repite
                                     su slot en el menú ⋮ y un id duplicado ahí no abriría. --}}
                                <form id="{{ $formIdRegenerar }}" method="POST" action="{{ route('panel.configuracion.revision.regenerar', $cuenta->id) }}" hidden>
                                    @csrf
                                </form>
                                <x-molecules.confirm-modal
                                    :id="$modalIdRegenerar"
                                    :form-id="$formIdRegenerar"
                                    :title="__('configuracion.revision.confirmar_regenerar_titulo')"
                                    :message="__('configuracion.revision.confirmar_regenerar', ['correo' => $cuenta->correo])"
                                    :confirm-label="__('configuracion.revision.regenerar')"
                                    tone="warning"
                                    modal-icon="refresh"
                                />

                                <form id="{{ $formIdQuitar }}" method="POST" action="{{ route('panel.configuracion.revision.quitar', $cuenta->id) }}" hidden>
                                    @csrf
                                    @method('DELETE')
                                </form>
                                <x-molecules.confirm-modal
                                    :id="$modalIdQuitar"
                                    :form-id="$formIdQuitar"
                                    :title="__('configuracion.revision.confirmar_quitar_titulo')"
                                    :message="__('configuracion.revision.confirmar_quitar', ['correo' => $cuenta->correo])"
                                    :confirm-label="__('configuracion.revision.quitar')"
                                />

                                <x-organisms.row-actions>
                                    <x-slot:transiciones>
                                        <x-molecules.row-action kind="transicion" tone="info" :modal="$modalIdRegenerar" icon="refresh" :label="__('configuracion.revision.regenerar')" />
                                    </x-slot:transiciones>
                                    <x-slot:eliminar>
                                        <x-molecules.row-action kind="eliminar" :modal="$modalIdQuitar" icon="delete" :label="__('configuracion.revision.quitar')" />
                                    </x-slot:eliminar>
                                </x-organisms.row-actions>
                            </div>
                        </div>
                    @endforeach
                </x-molecules.index-table>
            @endif

            <form method="POST" action="{{ route('panel.configuracion.revision.agregar') }}" autocomplete="off">
                @csrf
                <div class="ag-configuracion__campos">
                    <x-atoms.input
                        type="email"
                        name="correo"
                        :label="__('configuracion.revision.correo')"
                        :error="$errors->first('correo')"
                        :help="__('configuracion.revision.correo_ayuda')"
                        required
                        maxlength="190"
                        autocomplete="off"
                        data-1p-ignore
                        data-lpignore="true"
                        data-bwignore
                    />

                    <x-atoms.select
                        name="app"
                        :label="__('configuracion.revision.app')"
                        :options="[
                            'cliente' => __('configuracion.revision.app_cliente'),
                            'proveedor' => __('configuracion.revision.app_proveedor'),
                        ]"
                        :error="$errors->first('app')"
                        required
                    />

                    <x-atoms.input
                        type="text"
                        name="nota"
                        :label="__('configuracion.revision.nota')"
                        :error="$errors->first('nota')"
                        :help="__('configuracion.revision.nota_ayuda')"
                        maxlength="200"
                        autocomplete="off"
                        data-1p-ignore
                        data-lpignore="true"
                        data-bwignore
                    />
                </div>

                <x-atoms.button type="submit" variant="primary" icon="add">
                    {{ __('configuracion.revision.agregar') }}
                </x-atoms.button>
            </form>
        </div>
    </div>
</x-molecules.form-section>
