{{--
    Partial: formulario de cultivo, compartido por create.blade.php y edit.blade.php —
    arquetipo Formulario, §6.3 de docs/diseno/guia_pantalla_panel.md. Un solo campo: el nombre.

    Espera:
    - $cultivo (Cultivo|null): null en alta; el modelo en edición.
--}}
@php
    $esEdicion = $cultivo !== null;
    $accion = $esEdicion ? route('panel.cultivos.update', $cultivo) : route('panel.cultivos.store');
    $nombre = old('nombre', $cultivo?->nombre ?? '');
    $categoria = old('categoria', $cultivo?->categoria->value ?? \App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo::Cultivo->value);
    $opcionesCategoria = collect(\App\Dominios\Solicitudes\Dominio\CategoriaDeCultivo::cases())->mapWithKeys(fn ($caso) => [$caso->value => $caso->etiqueta()])->all();
@endphp

<form method="POST" action="{{ $accion }}" class="ag-proveedores" novalidate>
    @csrf
    @if ($esEdicion)
        @method('PUT')
    @endif

    <x-organisms.page-header
        :title="$esEdicion ? __('solicitudes.cultivos.editar_titulo', ['cultivo' => $cultivo->nombre]) : __('solicitudes.cultivos.crear_titulo')"
        :subtitle="__($esEdicion ? 'solicitudes.cultivos.editar_subtitulo' : 'solicitudes.cultivos.crear_subtitulo')"
    >
        <x-slot:actions>
            <x-molecules.boton-volver :href="route('panel.cultivos.index')" :label="__('solicitudes.cultivos.volver')" />
        </x-slot:actions>
    </x-organisms.page-header>

    @if (session('estado'))
        <x-molecules.alert-strip variant="success" icon="check_circle">
            {{ session('estado') }}
        </x-molecules.alert-strip>
    @endif

    <x-molecules.form-layout>
        <x-molecules.form-section
            accent="primary-2"
            :title="__('solicitudes.cultivos.seccion_datos')"
            :count="trans_choice('solicitudes.cultivos.campos_contador', 2, ['cantidad' => 2])"
        >
            <x-atoms.input
                class="ag-form-section__field--full"
                type="text"
                name="nombre"
                :label="__('solicitudes.cultivos.campo_nombre')"
                :value="$nombre"
                :help="__('solicitudes.cultivos.campo_nombre_ayuda')"
                :error="$errors->first('nombre')"
                maxlength="80"
                required
                autocomplete="off"
            />

            <x-atoms.select
                class="ag-form-section__field--full"
                name="categoria"
                :label="__('solicitudes.cultivos.col_categoria')"
                :options="$opcionesCategoria"
                :value="$categoria"
                :help="__('solicitudes.cultivos.campo_categoria_ayuda')"
                :error="$errors->first('categoria')"
                :searchable="false"
                required
            />
        </x-molecules.form-section>

        <x-organisms.form-actions-bar :status="__('solicitudes.cultivos.estado_form')">
            <x-slot:actions>
                <x-molecules.boton-volver :href="route('panel.cultivos.index')" cancelar />
                <x-atoms.button type="submit" variant="primary">{{ __('ui.action.save') }}</x-atoms.button>
            </x-slot:actions>
        </x-organisms.form-actions-bar>

        @if ($esEdicion)
            <x-slot:aside>
                <x-molecules.summary-card
                    :title="__('solicitudes.cultivos.aside_titulo')"
                    :items="[['label' => __('solicitudes.cultivos.aside_estado'), 'value' => __($cultivo->activo ? 'solicitudes.cultivos.estado_activo' : 'solicitudes.cultivos.estado_inactivo')]]"
                />
            </x-slot:aside>
        @endif
    </x-molecules.form-layout>
</form>
