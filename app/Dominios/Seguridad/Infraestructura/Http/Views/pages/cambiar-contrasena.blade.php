{{--
    Page: cambiar-contrasena (GET/POST /panel/cambiar-contrasena)
    ADR 0083: cambio obligatorio de contraseña del primer ingreso al panel.
    Sobre `auth-layout` (mismo layout que login y restablecer): mientras la
    cuenta no la cambie no hay panel, así que no lleva cáscara ni menú.

    Datos esperados: $accion (URL del POST).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'AgroYa') }} — {{ __('seguridad.cambiar_contrasena.titulo') }}</title>

    <x-head-marca />

    <x-atoms.tema-inicial />

    @vite('resources/css/app.css')
</head>
<body>
    <x-templates.auth-layout>
        <div class="ag-login-form">
            <x-atoms.logo variante="horizontal" size="md" class="ag-auth-layout__marca" />
            <div class="ag-login-form__panel">
                <div class="ag-login-form__header">
                    <h1 class="ag-login-form__title">{{ __('seguridad.cambiar_contrasena.titulo') }}</h1>
                    <p class="ag-login-form__subtitle">{{ __('seguridad.cambiar_contrasena.subtitulo') }}</p>
                </div>

                @if ($errors->any())
                    <div class="ag-login-form__error" role="alert">
                        <x-atoms.icon name="error" size="sm" />
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <form class="ag-login-form__form" method="POST" action="{{ $accion }}">
                    @csrf

                    <x-atoms.input
                        variant="line"
                        type="password"
                        name="password_actual"
                        :label="__('seguridad.cambiar_contrasena.campo_password_actual')"
                        icon="lock"
                        autocomplete="current-password"
                        :error="$errors->first('password_actual')"
                        :required="true"
                    />

                    <x-atoms.input
                        variant="line"
                        type="password"
                        name="password"
                        :label="__('seguridad.cambiar_contrasena.campo_password')"
                        :help="__('seguridad.cambiar_contrasena.campo_password_ayuda')"
                        icon="lock"
                        autocomplete="new-password"
                        :error="$errors->first('password')"
                        :required="true"
                    />

                    <x-atoms.input
                        variant="line"
                        type="password"
                        name="password_confirmation"
                        :label="__('seguridad.cambiar_contrasena.campo_password_confirmacion')"
                        icon="lock"
                        autocomplete="new-password"
                        :required="true"
                    />

                    <x-atoms.button
                        type="submit"
                        variant="primary"
                        size="lg"
                        :block="true"
                        icon="arrow_forward"
                        iconPosition="end"
                    >
                        {{ __('seguridad.cambiar_contrasena.boton_confirmar') }}
                    </x-atoms.button>
                </form>

                <button type="button" class="ag-login-form__link-back" data-ag-logout>
                    {{ __('ui.topbar.logout') }}
                </button>
            </div>
        </div>
    </x-templates.auth-layout>

    @vite('resources/js/app.js')
</body>
</html>
