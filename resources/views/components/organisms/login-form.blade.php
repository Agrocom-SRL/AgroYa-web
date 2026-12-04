{{--
    Organism: login-form (docs/diseno/sistema_diseno_panel.md §4.5)
    Estructura: dos tabs (ingreso / recuperar acceso) con panel de formulario
    + slot de error general.

    Tab "Ingreso": formulario real de autenticación con username/password en
    inputs de línea, checkbox "Recordarme", link "¿Olvidaste tu contraseña?"
    que cambia de tab, botón submit. NO implementa la autenticación (eso es
    frontend+backend, ADR 0004) — ni siquiera intercepta el submit: el POST
    real a `/login` responde JSON (App\Dominios\Seguridad\Infraestructura\Http\
    Controllers\Web\SesionController::store), así que quien conecte este
    organism a datos reales necesariamente lo hace vía fetch/Livewire, no un
    submit clásico con redirect — este componente solo deja el `<form>` con
    los nombres de campo correctos (`username`/`password`, los que espera
    IniciarSesionRequest) para que ese wiring no tenga que inventar nada.

    Tab "Recupera tu acceso" (tarea 66): `<form method="POST">` real con
    `@csrf`, a `$recuperarAction` — POST clásico con redirect (a diferencia
    del panel de ingreso, que responde JSON vía fetch): no hay JS que
    intercepte este submit, así que una recarga completa de página es el
    comportamiento esperado. El selector
    `document.querySelector('[data-ag-login-form] form')` de
    resources/js/pages/login.js sigue resolviendo al form de INGRESO nada
    más porque ese selector toma el primero que encuentra en el DOM (orden
    de aparición) — el de ingreso sigue siendo el primero.

    El tab arranca en "recuperar" (server-side, sin esperar al JS) cuando
    hay `recuperarEstado` (mensaje de éxito) o `recuperarEmailError` (falló
    la validación de forma del email) — así una respuesta tras el POST
    aparece en el mismo panel que la originó, nunca de vuelta en "ingreso".

    Props:
    - action (requerido): URL del POST de ingreso.
    - method (default "POST").
    - csrf (nullable): si se pasa, agrega el input oculto `_token` en AMBOS
      forms (ingreso y recuperar comparten el mismo token de la página).
    - titulo / subtitulo (nullable): copy del tab de ingreso, ya traducido
      por el llamador. Sin ellos, cae a `seguridad.login.titulo`/`subtitulo`
      ("Ingresa al sistema"). Hay un solo login para personal y clientes
      (16/9/2026), así que ese default le habla a los dos: por eso dice
      "sistema" y no "panel" — el cliente no tiene panel.
    - usernameValue (nullable): valor a repoblar tras un submit fallido.
    - usernameError / passwordError (nullable): error específico de ese
      campo, ya traducido por el llamador.
    - submitting (bool, default false): estado visual del botón (spinner +
      disabled, vía el átomo `button`) — quien conecte el fetch/Livewire
      decide cuándo vale true.
    - recuperarAction (requerido): URL del POST de recuperación.
    - recuperarEmailValue (nullable): valor a repoblar tras un submit fallido.
    - recuperarEmailError (nullable): error de validación de forma del email.
    - recuperarEstado (nullable): mensaje genérico ya traducido por el
      llamador ("si el correo existe, vas a recibir un enlace") — el mismo
      texto exista o no la cuenta, para no revelar qué correos existen.

    Slot (default): mensaje de error GENERAL (credenciales inválidas), ya
    traducido por el llamador. Vacío = no se renderiza.

    JS: resources/js/organisms/login-form.js maneja los tabs, roving tabindex,
    keyboard navigation (ArrowRight/ArrowLeft en los tabs cambia/activa el
    otro), y clicks en los links de cambio de tab. resources/js/pages/login.js
    intercepta el submit del tab de ingreso (fetch, ver comentario de ese
    archivo) y lee `data-label-error-credenciales`/`data-label-error-generico`
    del root de este organism para los mensajes de error de red/422 sin
    `message` — ya traducidos acá, nunca hardcodeados en el JS.
--}}
@props([
    'action',
    'method' => 'POST',
    'csrf' => null,
    'titulo' => null,
    'subtitulo' => null,
    'usernameValue' => null,
    'usernameError' => null,
    'passwordError' => null,
    'submitting' => false,
    'recuperarAction',
    'recuperarEmailValue' => null,
    'recuperarEmailError' => null,
    'recuperarEstado' => null,
])

@php
    // `filled()`, no `!== null`: quien llama pasa `$errors->first('email')`,
    // que devuelve CADENA VACÍA cuando no hay error de validación — nunca
    // `null`. Con la comparación estricta contra `null`, todo GET /login
    // arrancaba en el tab "recuperar acceso" aunque nadie hubiera pedido
    // recuperar nada.
    $arrancaEnRecuperar = filled($recuperarEstado) || filled($recuperarEmailError);
@endphp

<div
    {{ $attributes->class(['ag-login-form']) }}
    @if ($arrancaEnRecuperar) data-ag-login-tab-inicial="recuperar" @endif
    data-label-error-credenciales="{{ __('seguridad.login.error_credenciales') }}"
    data-label-error-generico="{{ __('seguridad.login.error_generico') }}"
>
    {{-- Logo horizontal de marca: una sola vez arriba de las pestañas, no se repite al cambiar de pestaña. --}}
    <x-atoms.logo variante="horizontal" size="md" class="ag-auth-layout__marca" />

    {{-- Tabs --}}
    <div role="tablist" class="ag-login-form__tabs" aria-label="{{ __('seguridad.login.tabs_aria_label') }}">
        <button
            role="tab"
            id="tab-ingreso"
            aria-controls="panel-ingreso"
            aria-selected="{{ $arrancaEnRecuperar ? 'false' : 'true' }}"
            tabindex="{{ $arrancaEnRecuperar ? '-1' : '0' }}"
            class="ag-login-form__tab"
        >
            {{ __('seguridad.login.tab_ingreso') }}
        </button>
        <button
            role="tab"
            id="tab-recuperar"
            aria-controls="panel-recuperar"
            aria-selected="{{ $arrancaEnRecuperar ? 'true' : 'false' }}"
            tabindex="{{ $arrancaEnRecuperar ? '0' : '-1' }}"
            class="ag-login-form__tab"
        >
            {{ __('seguridad.login.tab_recuperar') }}
        </button>
    </div>

    {{-- Panel Ingreso --}}
    <div
        role="tabpanel"
        id="panel-ingreso"
        aria-labelledby="tab-ingreso"
        data-ag-login-panel="ingreso"
        class="ag-login-form__panel"
        @if ($arrancaEnRecuperar) hidden @endif
    >
        <div class="ag-login-form__header">
            <h1 class="ag-login-form__title">{{ $titulo ?? __('seguridad.login.titulo') }}</h1>
            <p class="ag-login-form__subtitle">{{ $subtitulo ?? __('seguridad.login.subtitulo') }}</p>
        </div>

        @if ($slot->isNotEmpty())
            <div class="ag-login-form__error" role="alert">
                <x-atoms.icon name="error" size="sm" />
                <span>{{ $slot }}</span>
            </div>
        @endif

        <form class="ag-login-form__form" method="{{ $method }}" action="{{ $action }}">
            @if ($csrf)
                <input type="hidden" name="_token" value="{{ $csrf }}">
            @endif

            <input type="hidden" name="zona_horaria" data-ag-zona-horaria value="">

            <x-atoms.input
                variant="line"
                type="text"
                name="username"
                :label="__('seguridad.login.campo_usuario')"
                icon="person"
                autocomplete="username"
                :value="$usernameValue"
                :error="$usernameError"
                :required="true"
            />

            <x-atoms.input
                variant="line"
                type="password"
                name="password"
                :label="__('seguridad.login.campo_password')"
                icon="lock"
                autocomplete="current-password"
                :error="$passwordError"
                :required="true"
            />

            <div class="ag-login-form__actions">
                <x-atoms.checkbox
                    name="remember"
                    :label="__('seguridad.login.recordarme')"
                />

                <button
                    type="button"
                    class="ag-login-form__link"
                    data-ag-login-switch-tab="recuperar"
                >
                    {{ __('seguridad.login.olvido_password') }}
                </button>
            </div>

            <x-atoms.button
                type="submit"
                variant="primary"
                size="lg"
                :block="true"
                icon="arrow_forward"
                iconPosition="end"
                :loading="$submitting"
            >
                {{ $submitting ? __('seguridad.login.boton_ingresando') : __('seguridad.login.boton_ingresar') }}
            </x-atoms.button>
        </form>
    </div>

    {{-- Panel Recuperar Acceso --}}
    <div
        role="tabpanel"
        id="panel-recuperar"
        aria-labelledby="tab-recuperar"
        data-ag-login-panel="recuperar"
        class="ag-login-form__panel"
        @unless ($arrancaEnRecuperar) hidden @endunless
    >
        <div class="ag-login-form__header">
            <h1 class="ag-login-form__title">{{ __('seguridad.recuperar.titulo') }}</h1>
            <p class="ag-login-form__subtitle">{{ __('seguridad.recuperar.subtitulo') }}</p>
        </div>

        @if ($recuperarEstado)
            <div class="ag-login-form__error" role="status">
                <x-atoms.icon name="check_circle" size="sm" />
                <span>{{ $recuperarEstado }}</span>
            </div>
        @endif

        <form class="ag-login-form__form" method="POST" action="{{ $recuperarAction }}">
            @if ($csrf)
                <input type="hidden" name="_token" value="{{ $csrf }}">
            @endif

            <x-atoms.input
                variant="line"
                type="email"
                name="email"
                :label="__('seguridad.recuperar.campo_email')"
                icon="mail"
                autocomplete="email"
                :value="$recuperarEmailValue"
                :error="$recuperarEmailError"
                :required="true"
            />

            <x-atoms.button
                type="submit"
                variant="accent"
                size="lg"
                :block="true"
                icon="send"
                iconPosition="end"
            >
                {{ __('seguridad.recuperar.boton_enviar') }}
            </x-atoms.button>
        </form>

        <button
            type="button"
            class="ag-login-form__link-back"
            data-ag-login-switch-tab="ingreso"
        >
            {{ __('seguridad.recuperar.volver') }}
        </button>
    </div>

    {{-- Línea de sin alta pública --}}
    <p class="ag-login-form__sin-alta">{{ __('seguridad.auth.sin_alta_publica') }}</p>
</div>
