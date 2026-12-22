{{--
    Partial: formulario de alta a mano del dron de un operador. Arquetipo
    Formulario, §6.3 de docs/diseno/guia_pantalla_panel.md. Solo alta.

    Espera: $operadores (array<int, string>, id => nombre de persona, solo los que
    admiten altas) y $operadorElegido (?int). Las fotos y los documentos se
    cargan después; sin ellos el dron no se aprueba.
--}}
<form method="POST" action="{{ route('panel.cuentas.drones.store') }}" class="ag-drones" novalidate>
    @csrf

    <x-organisms.page-header
        :title="__('flota.alta_manual.titulo')"
        :subtitle="__('flota.alta_manual.subtitulo')"
    >
        <x-slot:actions>
            <x-molecules.boton-volver :href="route('panel.cuentas.drones.index')" :label="__('flota.drones.volver')" />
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
            :title="__('flota.alta_manual.seccion_dron')"
            :count="trans_choice('proveedores.campos_contador', 4, ['cantidad' => 4])"
        >
            @if (count($operadores) > 0)
                <x-atoms.select
                    name="operador_id"
                    id="dron-operador"
                    :label="__('flota.alta_manual.campo_proveedor')"
                    :options="$operadores"
                    :value="old('operador_id', $operadorElegido)"
                    :placeholder="__('flota.alta_manual.campo_proveedor_placeholder')"
                    :error="$errors->first('operador_id')"
                    class="ag-form-section__field--full"
                    required
                />
            @else
                <div class="ag-form-section__field--full">
                    <x-molecules.alert-strip variant="info" icon="info">
                        {{ __('flota.alta_manual.sin_operadores') }}
                        <a href="{{ route('panel.cuentas.operadores.create') }}">{{ __('flota.alta_manual.registrar_operador') }}</a>
                    </x-molecules.alert-strip>
                </div>
            @endif
            <x-atoms.input type="text" name="marca" :label="__('flota.alta_manual.campo_marca')" :value="old('marca', '')" :error="$errors->first('marca')" maxlength="60" required autocomplete="off" />
            <x-atoms.input type="text" name="modelo" :label="__('flota.alta_manual.campo_modelo')" :value="old('modelo', '')" :error="$errors->first('modelo')" maxlength="60" required autocomplete="off" />
            <x-atoms.input type="text" name="capacidad_tanque_l" :label="__('flota.alta_manual.campo_capacidad')" :value="old('capacidad_tanque_l', '')" :error="$errors->first('capacidad_tanque_l')" inputmode="decimal" required autocomplete="off" />
        </x-molecules.form-section>

        <x-organisms.form-actions-bar :status="__('flota.alta_manual.estado_form')">
            <x-slot:actions>
                <x-molecules.boton-volver :href="route('panel.cuentas.drones.index')" cancelar />
                <x-atoms.button type="submit" variant="primary">{{ __('flota.alta_manual.guardar') }}</x-atoms.button>
            </x-slot:actions>
        </x-organisms.form-actions-bar>
    </x-molecules.form-layout>
</form>
