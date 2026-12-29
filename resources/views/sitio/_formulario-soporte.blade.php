{{--
    Formulario público de soporte (ADR 0112), en `GET /soporte`. Envía a `POST /soporte`. Tras enviar muestra la
    confirmación con el número de ticket (`session('ticket_web')`: numero, via).
--}}
@php
    $enviado = session('ticket_web');
    $tipos = trans('soporte.web.tipos');
@endphp
<section class="s-tarjeta s-formulario" id="escribir" aria-labelledby="escribir-titulo">
    <h2 id="escribir-titulo">{{ __('soporte.web.titulo') }}</h2>

    @if ($enviado)
        <div class="s-formulario__confirmacion" role="status">
            <p><strong>{{ __('soporte.web.confirmacion.titulo', ['numero' => $enviado['numero']]) }}</strong></p>
            <p>{{ __('soporte.web.confirmacion.'.$enviado['via']) }}</p>
        </div>
    @else
        <p>{{ __('soporte.web.intro') }}</p>

        @if ($errors->any())
            <div class="s-formulario__errores" role="alert">
                <ul>
                    @foreach (array_unique($errors->all()) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                @if (session('ver_contacto'))
                    <p><a href="#soporte-contacto">{{ __('soporte.web.ver_contacto') }} ↓</a></p>
                @endif
            </div>
        @endif

        <form method="POST" action="{{ route('sitio.soporte.enviar') }}" class="s-formulario__campos">
            @csrf
            <input type="hidden" name="inicio" value="{{ \Illuminate\Support\Facades\Crypt::encryptString(now()->getTimestamp().'|'.\Illuminate\Support\Str::uuid()) }}">
            <div class="s-formulario__trampa" aria-hidden="true">
                <label for="sitio_web">{{ __('soporte.web.trampa') }}</label>
                <input type="text" id="sitio_web" name="sitio_web" tabindex="-1" autocomplete="off">
            </div>

            <p class="s-campo s-campo--ancho">
                <label for="nombre">{{ __('soporte.web.etiquetas.nombre') }}</label>
                <input type="text" id="nombre" name="nombre" value="{{ old('nombre') }}" maxlength="120" autocomplete="name" required @error('nombre') aria-invalid="true" @enderror>
            </p>
            <p class="s-campo">
                <label for="correo">{{ __('soporte.web.etiquetas.correo') }}</label>
                <input type="email" id="correo" name="correo" value="{{ old('correo') }}" maxlength="190" autocomplete="email" aria-describedby="contacto-ayuda" @error('correo') aria-invalid="true" @enderror>
            </p>
            <p class="s-campo">
                <label for="celular">{{ __('soporte.web.etiquetas.celular') }}</label>
                <input type="tel" id="celular" name="celular" value="{{ old('celular') }}" maxlength="30" autocomplete="tel" placeholder="+591" aria-describedby="contacto-ayuda" @error('celular') aria-invalid="true" @enderror>
            </p>
            <p class="s-formulario__ayuda s-campo--ancho" id="contacto-ayuda">{{ __('soporte.web.ayuda_contacto') }}</p>
            <p class="s-campo s-campo--ancho">
                <label for="tipo">{{ __('soporte.web.etiquetas.tipo') }}</label>
                <select id="tipo" name="tipo" required @error('tipo') aria-invalid="true" @enderror>
                    @foreach ($tipos as $valor => $texto)
                        <option value="{{ $valor }}" @selected(old('tipo') === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </p>
            <p class="s-campo s-campo--ancho">
                <label for="mensaje">{{ __('soporte.web.etiquetas.mensaje') }}</label>
                <textarea id="mensaje" name="mensaje" rows="6" minlength="10" maxlength="2000" required @error('mensaje') aria-invalid="true" @enderror>{{ old('mensaje') }}</textarea>
            </p>

            <p class="s-formulario__ayuda s-campo--ancho">
                {{ __('soporte.web.privacidad') }}
                <a href="{{ route('legal.privacidad') }}">{{ __('soporte.web.privacidad_enlace') }}</a>.
            </p>
            <p class="s-campo--ancho">
                <button type="submit" class="s-boton s-boton--primario">{{ __('soporte.web.enviar') }}</button>
            </p>
        </form>
    @endif
</section>
