{{--
    Una sección del editor legal (ver FormularioLegal). Sirve para las secciones existentes y,
    con $indice = '__INDICE__' y $campos vacío, para el <template> del que el JS clona las nuevas.
    El índice solo hace únicos los `name`: el orden de las secciones es el del DOM.

    Datos: $indice (int|string), $campos (array de FormularioLegal::aFormulario()['secciones'][n]),
    $errores (MessageBag).
--}}
@php
    $nombre = fn (string $campo): string => "secciones[{$indice}][{$campo}]";
    $error = fn (string $campo): ?string => $errores->first("secciones.{$indice}.{$campo}") ?: null;
    $claves = collect(json_decode($campos['condicionales'] ?? '', true) ?: [])->pluck('si')->filter()->implode(', ');
@endphp
<fieldset class="ag-editor-legal__seccion" data-editor-legal-seccion>
    <div class="ag-editor-legal__seccion-cabecera">
        <legend class="ag-editor-legal__seccion-nombre">{{ __('legal.panel.editor.seccion') }}</legend>
        <div class="ag-editor-legal__seccion-acciones">
            <x-atoms.button variant="neutral-outline" size="sm" icon="arrow_upward" data-editor-legal-accion="subir" :aria-label="__('legal.panel.editor.subir')" :title="__('legal.panel.editor.subir')" />
            <x-atoms.button variant="neutral-outline" size="sm" icon="arrow_downward" data-editor-legal-accion="bajar" :aria-label="__('legal.panel.editor.bajar')" :title="__('legal.panel.editor.bajar')" />
            <x-atoms.button variant="neutral-outline" size="sm" icon="delete" data-editor-legal-accion="quitar" :aria-label="__('legal.panel.editor.quitar')" :title="__('legal.panel.editor.quitar')" />
        </div>
    </div>

    <div class="ag-editor-legal__campo" data-campo="titulo" data-error="{{ $error('titulo') }}">
    <x-atoms.input
        :name="$nombre('titulo')"
        :label="__('legal.panel.editor.seccion_titulo')"
        :value="$campos['titulo'] ?? ''"
        :error="$error('titulo')"
        required
    />
    </div>
    <div class="ag-editor-legal__campo" data-campo="parrafos" data-error="{{ $error('parrafos') }}">
    <x-atoms.textarea
        :name="$nombre('parrafos')"
        :label="__('legal.panel.editor.parrafos')"
        :help="__('legal.panel.editor.parrafos_ayuda')"
        :value="$campos['parrafos'] ?? ''"
        :error="$error('parrafos')"
        :rows="4"
    />
    </div>
    <div class="ag-editor-legal__campo" data-campo="items" data-error="{{ $error('items') }}">
    <x-atoms.textarea
        :name="$nombre('items')"
        :label="__('legal.panel.editor.items')"
        :help="__('legal.panel.editor.items_ayuda')"
        :value="$campos['items'] ?? ''"
        :error="$error('items')"
        :rows="4"
    />
    </div>
    <div class="ag-editor-legal__campo" data-campo="parrafos_finales" data-error="{{ $error('parrafos_finales') }}">
    <x-atoms.textarea
        :name="$nombre('parrafos_finales')"
        :label="__('legal.panel.editor.parrafos_finales')"
        :help="__('legal.panel.editor.parrafos_ayuda')"
        :value="$campos['parrafos_finales'] ?? ''"
        :error="$error('parrafos_finales')"
        :rows="2"
    />
    </div>
    <div class="ag-editor-legal__campo" data-campo="preguntas" data-error="{{ $error('preguntas') }}">
    <x-atoms.textarea
        :name="$nombre('preguntas')"
        :label="__('legal.panel.editor.preguntas')"
        :help="__('legal.panel.editor.preguntas_ayuda')"
        :value="$campos['preguntas'] ?? ''"
        :error="$error('preguntas')"
        :rows="4"
    />
    </div>

    <input type="hidden" data-condicionales name="{{ $nombre('condicionales') }}" value="{{ $campos['condicionales'] ?? '' }}">
    @if ($claves !== '')
        <p class="ag-editor-legal__nota ag-editor-legal__campo">{{ __('legal.panel.editor.condicionales', ['claves' => $claves]) }}</p>
    @endif
    @if ($error('condicionales'))
        <p class="ag-editor-legal__nota ag-editor-legal__nota--error">{{ $error('condicionales') }}</p>
    @endif
</fieldset>
