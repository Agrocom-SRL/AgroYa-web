{{--
    Partial: formulario de alta a mano de una propiedad de un cliente. Arquetipo
    Formulario, §6.3 de docs/diseno/guia_pantalla_panel.md. Solo alta.

    Espera: $clientes (array<int, string>, id => razón social) y $clienteElegido (?int).
--}}
<form method="POST" action="{{ route('panel.cuentas.propiedades.store') }}" class="ag-propiedades" novalidate>
    @csrf

    <x-organisms.page-header
        :title="__('solicitudes.propiedades.registrar_titulo')"
        :subtitle="__('solicitudes.propiedades.registrar_subtitulo')"
    >
        <x-slot:actions>
            <x-molecules.boton-volver :href="route('panel.cuentas.propiedades.index')" :label="__('solicitudes.propiedades.volver')" />
        </x-slot:actions>
    </x-organisms.page-header>

    @if (session('estado'))
        <x-molecules.alert-strip variant="success" icon="check_circle">
            {{ session('estado') }}
        </x-molecules.alert-strip>
    @endif

    @if ($errors->has('estado'))
        <x-molecules.alert-strip variant="danger" icon="error">
            {{ $errors->first('estado') }}
        </x-molecules.alert-strip>
    @endif

    <x-molecules.form-layout>
        <x-molecules.form-section
            accent="primary-2"
            :title="__('solicitudes.propiedades.registrar_seccion_cliente')"
            :count="trans_choice('solicitudes.panel.campos_contador', 1, ['cantidad' => 1])"
        >
            <x-atoms.select
                name="cliente_id"
                id="propiedad-cliente"
                :label="__('solicitudes.propiedades.registrar_campo_cliente')"
                :options="$clientes"
                :value="old('cliente_id', $clienteElegido)"
                :placeholder="__('solicitudes.propiedades.registrar_campo_cliente_placeholder')"
                :error="$errors->first('cliente_id')"
                class="ag-form-section__field--full"
                required
            />
        </x-molecules.form-section>

        <x-molecules.form-section
            accent="primary-2"
            :title="__('solicitudes.propiedades.registrar_seccion_propiedad')"
            :count="trans_choice('solicitudes.panel.campos_contador', 6, ['cantidad' => 6])"
        >
            <x-atoms.input
                type="text"
                name="nombre"
                :label="__('solicitudes.campos.nombre')"
                :value="old('nombre', '')"
                :error="$errors->first('nombre')"
                maxlength="120"
                required
                autocomplete="off"
            />
            <x-atoms.input
                type="text"
                name="hectareas"
                :label="__('solicitudes.campos.hectareas')"
                :value="old('hectareas', '')"
                :error="$errors->first('hectareas')"
                inputmode="decimal"
                required
                autocomplete="off"
            />
            @php
                $opcionesCultivos = $cultivosPorCategoria
                    ->map(fn ($cultivos) => $cultivos
                        ->pluck('nombre')
                        ->mapWithKeys(fn ($nombre) => [$nombre => $nombre])
                        ->all()
                    )
                    ->all();
            @endphp
            <x-atoms.select
                name="cultivo"
                id="propiedad-cultivo"
                :label="__('solicitudes.campos.cultivo')"
                :options="$opcionesCultivos"
                :value="old('cultivo', '')"
                :error="$errors->first('cultivo')"
                :placeholder="__('solicitudes.propiedades.registrar_cultivo_placeholder')"
            />
            <x-atoms.input
                type="text"
                name="municipio"
                :label="__('solicitudes.campos.municipio')"
                :value="old('municipio', '')"
                :error="$errors->first('municipio')"
                maxlength="120"
                autocomplete="off"
            />
            <x-atoms.select
                name="departamento_codigo"
                id="propiedad-departamento"
                :label="__('solicitudes.campos.departamento_codigo')"
                :options="[]"
                :value="old('departamento_codigo', '')"
                :error="$errors->first('departamento_codigo')"
                :placeholder="__('solicitudes.propiedades.registrar_departamento_placeholder')"
                autocomplete="off"
            />
            <x-atoms.select
                name="provincia_codigo"
                id="propiedad-provincia"
                :label="__('solicitudes.campos.provincia_codigo')"
                :options="[]"
                :value="old('provincia_codigo', '')"
                :error="$errors->first('provincia_codigo')"
                :placeholder="__('solicitudes.propiedades.registrar_provincia_placeholder')"
                autocomplete="off"
            />
        </x-molecules.form-section>

        <x-molecules.form-section
            accent="primary-2"
            :title="__('solicitudes.propiedades.registrar_seccion_detalles')"
            :count="trans_choice('solicitudes.panel.campos_contador', 3, ['cantidad' => 3])"
        >
            <x-atoms.input
                type="text"
                name="referencias_acceso"
                :label="__('solicitudes.campos.referencias_acceso')"
                :value="old('referencias_acceso', '')"
                :error="$errors->first('referencias_acceso')"
                maxlength="1000"
                autocomplete="off"
            />
            <x-atoms.input
                type="text"
                name="colindantes_sensibles"
                :label="__('solicitudes.campos.colindantes_sensibles')"
                :value="old('colindantes_sensibles', '')"
                :error="$errors->first('colindantes_sensibles')"
                maxlength="1000"
                autocomplete="off"
            />
            <div class="ag-form-section__field">
                <x-atoms.checkbox
                    name="acceso_dificil"
                    id="propiedad-acceso-dificil"
                    :label="__('solicitudes.campos.acceso_dificil')"
                    :value="old('acceso_dificil', '')"
                    :error="$errors->first('acceso_dificil')"
                />
            </div>
        </x-molecules.form-section>

        <x-molecules.form-section
            accent="primary-2"
            :title="__('solicitudes.propiedades.registrar_seccion_ubicacion')"
            :count="trans_choice('solicitudes.panel.campos_contador', 2, ['cantidad' => 2])"
            :help="__('solicitudes.propiedades.ubicacion_ayuda_seccion')"
        >
            @php
                $tieneUbicacion = old('latitud') || old('longitud');
            @endphp
            @if ($tieneUbicacion)
                <input type="hidden" name="geometria[type]" value="Point" />
            @endif
            <x-atoms.input
                type="text"
                name="latitud"
                id="propiedad-latitud"
                :label="__('solicitudes.campos.latitud')"
                :value="old('latitud', '')"
                :error="$errors->first('latitud')"
                inputmode="decimal"
                placeholder="-17.7833"
                autocomplete="off"
            />
            <x-atoms.input
                type="text"
                name="longitud"
                id="propiedad-longitud"
                :label="__('solicitudes.campos.longitud')"
                :value="old('longitud', '')"
                :error="$errors->first('longitud')"
                inputmode="decimal"
                placeholder="-63.1821"
                autocomplete="off"
            />
        </x-molecules.form-section>
    </x-molecules.form-layout>

    <x-organisms.form-actions-bar :status="__('solicitudes.propiedades.registrar_estado_form')">
        <x-slot:actions>
            <x-molecules.boton-volver :href="route('panel.cuentas.propiedades.index')" cancelar />
            <x-atoms.button type="submit" variant="primary">{{ __('solicitudes.propiedades.registrar_guardar') }}</x-atoms.button>
        </x-slot:actions>
    </x-organisms.form-actions-bar>
</form>
