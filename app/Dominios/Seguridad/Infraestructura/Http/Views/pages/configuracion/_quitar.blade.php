{{--
    Parcial: los formularios `DELETE` de «Quitar» de una pestaña (ver `_campo.blade.php`).
    Van FUERA del formulario de guardar; el botón de confirmar del modal los envía por su `id`.
    Variables: $filas, $grupo, $puedeEditar.
--}}
@if ($puedeEditar)
    @foreach ($filas as $fila)
        @if ($fila['origen'] === 'panel')
            <form
                id="ag-cfg-quitar-{{ substr(md5($fila['clave']), 0, 10) }}"
                method="POST"
                action="{{ route('panel.configuracion.eliminar', ['grupo' => $grupo, 'clave' => $fila['clave']]) }}"
                hidden
            >
                @csrf
                @method('DELETE')
            </form>
        @endif
    @endforeach
@endif
