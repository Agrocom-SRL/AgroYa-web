{{--
    Parcial: alerta de peligro del sitio público (`.s-alerta-peligro`): título en
    rojo y fondo rojo suave, para lo que no se deshace (p. ej. en eliminar cuenta).
    Solo para lo más delicado: si todo es alerta, nada lo es.

    Variables: $titulo (string), $texto (string), $nivel (int, nivel del título; 3 por defecto).
--}}
@php($nivel = $nivel ?? 3)
<div class="s-alerta-peligro" role="note">
    <h{{ $nivel }} class="s-alerta-peligro__titulo">
        <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2.5a1.6 1.6 0 0 1 1.39.8l9.3 16.1a1.6 1.6 0 0 1-1.39 2.4H2.7a1.6 1.6 0 0 1-1.39-2.4l9.3-16.1A1.6 1.6 0 0 1 12 2.5Zm0 6a1 1 0 0 0-1 1v4.5a1 1 0 0 0 2 0V9.5a1 1 0 0 0-1-1Zm0 8.25a1.25 1.25 0 1 0 0 2.5 1.25 1.25 0 0 0 0-2.5Z"/></svg>
        <span>{{ $titulo }}</span>
    </h{{ $nivel }}>
    <p>{{ $texto }}</p>
</div>
