{{--
    Pestaña «Cuentas de revisión» (ADR 0097): correos de App Store y Google Play que entran con un código fijo.
    El código se muestra para copiarlo a App Store Connect o a Play Console.
    Variables: $cuentasDeRevision (colección de cuentas), $revisionActivas (boolean).
--}}
<div class="ag-configuracion__revision">
    <div class="ag-configuracion__revision-header">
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
</div>

<x-molecules.form-section
    :title="__('configuracion.revision.titulo')"
    :count="trans_choice('configuracion.revision.contador', $cuentasDeRevision->count(), ['cantidad' => $cuentasDeRevision->count()])"
>

    @if ($cuentasDeRevision->isEmpty())
        <x-molecules.empty-state
            icon="mail"
            :title="__('configuracion.revision.vacio_titulo')"
            :detail="__('configuracion.revision.vacio_detalle')"
        />
    @else
        <x-molecules.index-table
            columns="1fr 1fr 2fr var(--ag-row-actions-width)"
            class="ag-configuracion__cuentas"
        >
            <x-slot:head>
                <div role="columnheader" class="ag-index-table__cell">{{ __('configuracion.revision.correo') }}</div>
                <div role="columnheader" class="ag-index-table__cell">{{ __('configuracion.revision.app') }}</div>
                <div role="columnheader" class="ag-index-table__cell">{{ __('configuracion.revision.codigo') }}</div>
                <div role="columnheader" class="ag-index-table__cell">{{ __('ui.tabla.col_acciones') }}</div>
            </x-slot:head>

            @foreach ($cuentasDeRevision as $cuenta)
                <div role="row" class="ag-index-table__row">
                    <div class="ag-index-table__cell">
                        <span class="ag-configuracion__correo">{{ $cuenta->correo }}</span>
                        <x-atoms.badge variant="success" icon="verified">
                            {{ __('configuracion.revision.insignia') }}
                        </x-atoms.badge>
                        @if ($cuenta->nota)
                            <p class="ag-configuracion__nota">{{ $cuenta->nota }}</p>
                        @endif
                    </div>
                    <div class="ag-index-table__cell">
                        {{ __('configuracion.revision.app_'.$cuenta->app) }}
                    </div>
                    <div class="ag-index-table__cell">
                        <code class="ag-configuracion__codigo">{{ $cuenta->codigo }}</code>
                    </div>
                    <div class="ag-index-table__cell">
                        <x-organisms.row-actions>
                            <x-slot:transiciones>
                                <form method="POST" action="{{ route('panel.configuracion.revision.regenerar', $cuenta->id) }}" class="ag-row-action">
                                    @csrf
                                    <x-atoms.button type="submit" variant="info-outline" icon="refresh" size="sm">
                                        {{ __('configuracion.revision.regenerar') }}
                                    </x-atoms.button>
                                </form>
                            </x-slot:transiciones>
                            <x-slot:eliminar>
                                <form method="POST" action="{{ route('panel.configuracion.revision.quitar', $cuenta->id) }}" class="ag-row-action">
                                    @csrf
                                    @method('DELETE')
                                    <x-atoms.button type="submit" icon="delete" size="sm">
                                        {{ __('configuracion.revision.quitar') }}
                                    </x-atoms.button>
                                </form>
                            </x-slot:eliminar>
                        </x-organisms.row-actions>
                    </div>
                </div>
            @endforeach
        </x-molecules.index-table>
    @endif

    <form method="POST" action="{{ route('panel.configuracion.revision.agregar') }}" autocomplete="off" class="ag-configuracion__form-agregar">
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
</x-molecules.form-section>
