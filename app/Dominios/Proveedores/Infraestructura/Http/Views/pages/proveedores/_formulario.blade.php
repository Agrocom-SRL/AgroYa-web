{{--
    Partial: formulario de alta a mano de un proveedor. Decisión del dueño (2026-12-21, ADR 0101): toda
    alta desde el panel es un operador independiente (su propio proveedor); ya no nacen empresas
    (`tercero`) con varios operadores por aquí.
    Arquetipo Formulario, §6.3 de docs/diseno/guia_pantalla_panel.md. Solo alta.

    Espera: $tipos (list<TipoProveedor>, hoy siempre [Independiente]). Los datos de la persona los pide
    el mismo registro que la app. Tras un error de validación, `old()` repuebla los campos. La cuenta
    no lleva usuario ni contraseña: el titular entra a su app con el celular y el
    código de un solo uso (ADR 0086).
--}}
@php
    $opcionesTipo = collect($tipos)->mapWithKeys(fn ($tipo) => [$tipo->value => __('proveedores.tipo.'.$tipo->value)])->all();
@endphp

<form method="POST" action="{{ route('panel.cuentas.proveedores.store') }}" class="ag-proveedores" novalidate>
    @csrf

    <x-organisms.page-header
        :title="__('proveedores.alta_manual.proveedor_titulo')"
        :subtitle="__('proveedores.alta_manual.proveedor_subtitulo')"
    >
        <x-slot:actions>
            {{-- F5 (ADR 0096): "Proveedores" ya no tiene listado propio (redirige a Operadores); el volver va directo ahí. --}}
            <x-molecules.boton-volver :href="route('panel.cuentas.operadores.index')" :label="__('proveedores.operadores.volver')" />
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
            :title="__('proveedores.alta_manual.seccion_proveedor')"
            :count="__('proveedores.campos_contador', ['cantidad' => 7])"
        >
            <x-atoms.radio-group
                name="tipo"
                :label="__('proveedores.alta_manual.campo_tipo')"
                :options="$opcionesTipo"
                :value="old('tipo', 'independiente')"
                :help="__('proveedores.alta_manual.tipo_ayuda')"
                :error="$errors->first('tipo')"
                class="ag-form-section__field--full"
                required
            />
            <x-atoms.input type="text" name="razon_social" :label="__('proveedores.alta_manual.campo_razon_social')" :value="old('razon_social', '')" :error="$errors->first('razon_social')" maxlength="150" required autocomplete="off" />
            <x-atoms.input type="text" name="empresa" :label="__('proveedores.alta_manual.campo_empresa')" :value="old('empresa', '')" :help="__('proveedores.alta_manual.campo_empresa_ayuda')" :error="$errors->first('empresa')" maxlength="150" autocomplete="off" />
            <x-atoms.input type="text" name="documento_fiscal" :label="__('proveedores.alta_manual.campo_documento_fiscal')" :value="old('documento_fiscal', '')" :error="$errors->first('documento_fiscal')" maxlength="30" required autocomplete="off" />
            <x-atoms.input type="tel" name="telefono" :label="__('proveedores.alta_manual.campo_telefono')" :value="old('telefono', '')" :help="__('proveedores.alta_manual.campo_telefono_ayuda')" :error="$errors->first('telefono')" maxlength="30" required autocomplete="off" />
        </x-molecules.form-section>

        <x-molecules.form-section
            accent="distintivo-1"
            :title="__('proveedores.alta_manual.seccion_persona')"
            :count="__('proveedores.campos_contador', ['cantidad' => 4])"
        >
            <x-atoms.input type="text" name="nombres" :label="__('proveedores.alta_manual.campo_nombres')" :value="old('nombres', '')" :error="$errors->first('nombres')" maxlength="80" required autocomplete="off" />
            <x-atoms.input type="text" name="apellidos" :label="__('proveedores.alta_manual.campo_apellidos')" :value="old('apellidos', '')" :error="$errors->first('apellidos')" maxlength="80" required autocomplete="off" />
            <x-atoms.input type="text" name="documento_identidad" :label="__('proveedores.alta_manual.campo_documento_identidad')" :value="old('documento_identidad', '')" :error="$errors->first('documento_identidad')" maxlength="30" required autocomplete="off" />
            <x-atoms.checkbox name="mayor_de_edad" :label="__('proveedores.alta_manual.campo_mayor_de_edad')" :checked="old('mayor_de_edad') !== null" :error="$errors->first('mayor_de_edad')" required />
        </x-molecules.form-section>

        <x-molecules.form-section
            accent="info"
            :title="__('proveedores.alta_manual.seccion_cuenta')"
            :count="__('proveedores.campos_contador', ['cantidad' => 2])"
        >
            <x-atoms.input type="text" name="nombre" :label="__('proveedores.alta_manual.campo_nombre')" :value="old('nombre', '')" :error="$errors->first('nombre')" maxlength="150" required autocomplete="off" />
            <x-atoms.input type="email" name="email" :label="__('proveedores.alta_manual.campo_correo')" :value="old('email', '')" :help="__('proveedores.alta_manual.campo_correo_ayuda')" :error="$errors->first('email')" maxlength="150" required autocomplete="off" />
        </x-molecules.form-section>

        <x-organisms.form-actions-bar :status="__('proveedores.alta_manual.estado_form')">
            <x-slot:actions>
                <x-molecules.boton-volver :href="route('panel.cuentas.operadores.index')" cancelar />
                <x-atoms.button type="submit" variant="primary">{{ __('proveedores.alta_manual.guardar') }}</x-atoms.button>
            </x-slot:actions>
        </x-organisms.form-actions-bar>
    </x-molecules.form-layout>
</form>
