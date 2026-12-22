{{--
    Organism: carga-documentos (`.ag-carga-docs`)
    La oficina sube varios archivos de una vez en nombre de una persona: los elige o los arrastra, ve la vista
    previa de cada uno ANTES de subirlo, indica a qué documento corresponde y los sube en una cola. Cada archivo es
    una petición independiente (progreso, éxito, error y reintento por archivo). La lógica vive en
    `resources/js/organisms/carga-documentos.js`; el servidor decide si el archivo es una versión nueva o un
    reemplazo pendiente de verificación.

    Props:
    - url (requerido): ruta de `POST panel.verificacion.documentos.subir`.
    - sujetoTipo, sujetoId (requeridos): a quién pertenecen los documentos.
    - tipos (requerido): mapa valor => etiqueta de los documentos que se pueden subir.
    - maxMb (requerido): peso máximo por archivo.
    - extensiones (requerido): lista de extensiones admitidas.
--}}
@props([
    'url',
    'sujetoTipo',
    'sujetoId',
    'tipos' => [],
    'maxMb' => 50,
    'extensiones' => [],
    'clavesIdioma' => 'proveedores.documentos.carga',
    'estaVacio' => true,
])

@php
    $t = fn (string $clave, array $r = []) => __($clavesIdioma.'.'.$clave, $r);
    $textos = collect(['requisito', 'sin_requisito', 'subir', 'quitar', 'reintentar', 'en_cola', 'subiendo', 'subido', 'subido_reemplazo', 'error', 'error_red', 'sin_vista', 'formato_no_admitido', 'selfie_solo_imagen', 'queda_en_revision'])
        ->mapWithKeys(fn (string $clave) => [$clave => $t($clave)])
        ->put('peso_excedido', $t('peso_excedido', ['mb' => $maxMb]))
        ->all();
    $expandido = $estaVacio;
@endphp

<section
    class="ag-carga-docs"
    data-ag-carga-docs
    data-url="{{ $url }}"
    data-sujeto-tipo="{{ $sujetoTipo }}"
    data-sujeto-id="{{ $sujetoId }}"
    data-max-bytes="{{ $maxMb * 1024 * 1024 }}"
    data-extensiones="{{ implode(',', $extensiones) }}"
    aria-labelledby="ag-carga-docs-titulo"
>
    <div class="ag-carga-docs__header">
        <h3 class="ag-carga-docs__titulo" id="ag-carga-docs-titulo">{{ $t('titulo') }}</h3>
        <x-atoms.button
            type="button"
            variant="text"
            size="sm"
            icon="expand_more"
            data-carga="btn-plegable"
            :aria-expanded="$expandido ? 'true' : 'false'"
            aria-controls="ag-carga-docs-contenido"
            class="ag-carga-docs__btn-plegable"
            :aria-label="$expandido ? __('ui.plegable.contraer') : __('ui.plegable.expandir')"
        />
    </div>

    <div class="ag-carga-docs__contenido @if(!$expandido) ag-carga-docs__contenido--plegado @endif" id="ag-carga-docs-contenido">
        <p class="ag-carga-docs__ayuda">{{ $t('ayuda', ['mb' => $maxMb]) }}</p>

        <div class="ag-carga-docs__zona" data-carga="zona">
        <x-atoms.icon name="upload_file" size="lg" />
        <span>{{ $t('zona') }}</span>
        <label class="ag-button ag-button--outline ag-button--md">
            <x-atoms.icon name="add_photo_alternate" size="sm" class="ag-button__icon" />
            {{ $t('elegir') }}
            <input type="file" class="ag-carga-docs__entrada" data-carga="entrada" multiple accept="image/*,application/pdf,.heic,.heif,.avif">
        </label>
    </div>

        <ul class="ag-carga-docs__cola" data-carga="cola" aria-label="{{ $t('cola') }}" aria-live="polite"></ul>

        <div class="ag-carga-docs__pie" data-carga="pie" hidden>
            <x-atoms.button type="button" variant="primary" icon="upload" data-carga="subir-todos">{{ $t('subir_todos') }}</x-atoms.button>
            <x-atoms.button
                type="button"
                variant="text"
                data-carga="recargar"
                hidden
                class="ag-carga-docs__recargar"
            >
                {{ $t('recargar') }}
            </x-atoms.button>
        </div>
    </div>

    <script type="application/json" data-carga="datos">@json(['tipos' => $tipos, 'textos' => $textos])</script>
</section>
