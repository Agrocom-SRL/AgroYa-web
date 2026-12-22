{{--
    Organism: cuentas/fotos-dron-subir
    Sección para subir fotos del dron desde el panel administrativo.
    El admin puede subir una o más fotos que el operador debe haber cargado.

    Props:
    - dronId: ID del dron
    - ruta: ruta URL para POST
    - token: CSRF token
    - permiso: si true, muestra el formulario; si false, solo muestra info
--}}
@props([
    'dronId',
    'ruta',
    'token',
    'permiso' => false,
])

@if ($permiso)
<div class="ag-fotos-dron-subir">
    <div class="ag-fotos-dron-subir__input-wrapper">
        <input
            type="file"
            id="foto-dron-input"
            name="archivo"
            accept="image/jpeg,image/png,image/webp,image/gif,.heic,.heif,.avif"
            multiple
            class="ag-fotos-dron-subir__input"
            data-ruta="{{ $ruta }}"
            data-token="{{ $token }}"
        >
        <label for="foto-dron-input" class="ag-fotos-dron-subir__label">
            <span class="ag-fotos-dron-subir__icon">📸</span>
            <span class="ag-fotos-dron-subir__text">{{ __('flota.fotos.subir_desde_panel') }}</span>
        </label>
    </div>

    <div id="fotos-dron-carga" class="ag-fotos-dron-subir__lista"></div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('foto-dron-input');
    const lista = document.getElementById('fotos-dron-carga');
    const ruta = input.dataset.ruta;
    const token = input.dataset.token;

    if (!input) return;

    input.addEventListener('change', async function(e) {
        const archivos = Array.from(e.target.files);
        if (archivos.length === 0) return;

        lista.innerHTML = '';

        for (const archivo of archivos) {
            const itemId = 'item-' + Math.random().toString(36).substr(2, 9);
            const item = document.createElement('div');
            item.id = itemId;
            item.className = 'ag-fotos-dron-subir__item';
            item.innerHTML = `
                <div class="ag-fotos-dron-subir__item-nombre">${archivo.name}</div>
                <div class="ag-fotos-dron-subir__item-estado">{{ __('flota.fotos.subiendo') }}</div>
            `;
            lista.appendChild(item);

            await subirFoto(archivo, itemId, ruta, token);
        }

        // Limpiar input después de cargar
        input.value = '';
    });

    async function subirFoto(archivo, itemId, ruta, token) {
        const item = document.getElementById(itemId);
        const formData = new FormData();
        formData.append('archivo', archivo);
        formData.append('_token', token);

        try {
            const response = await fetch(ruta, {
                method: 'POST',
                body: formData,
                headers: {
                    'Accept': 'application/json'
                }
            });

            const data = await response.json();

            if (response.ok) {
                item.classList.add('ag-fotos-dron-subir__item--exito');
                item.querySelector('.ag-fotos-dron-subir__item-estado').textContent = '✓ {{ __('flota.fotos.subida') }}';
                // Recargar la página para ver la nueva foto
                setTimeout(() => location.reload(), 1500);
            } else {
                item.classList.add('ag-fotos-dron-subir__item--error');
                item.querySelector('.ag-fotos-dron-subir__item-estado').textContent = '✗ ' + (data.message || '{{ __('flota.fotos.error') }}');
            }
        } catch (error) {
            item.classList.add('ag-fotos-dron-subir__item--error');
            item.querySelector('.ag-fotos-dron-subir__item-estado').textContent = '✗ {{ __('flota.fotos.error_red') }}';
        }
    }
});
</script>

<style>
.ag-fotos-dron-subir {
    margin-top: 1rem;
}

.ag-fotos-dron-subir__input-wrapper {
    position: relative;
    display: inline-block;
    width: 100%;
}

.ag-fotos-dron-subir__input {
    display: none;
}

.ag-fotos-dron-subir__label {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 1rem;
    border: 2px dashed var(--color-border-soft);
    border-radius: 0.5rem;
    cursor: pointer;
    transition: all 0.2s ease;
    background-color: var(--color-bg-soft);
    color: var(--color-text-secondary);
}

.ag-fotos-dron-subir__label:hover {
    border-color: var(--color-primary);
    background-color: var(--color-primary-soft);
    color: var(--color-primary);
}

.ag-fotos-dron-subir__icon {
    font-size: 1.5rem;
}

.ag-fotos-dron-subir__text {
    font-weight: 500;
}

.ag-fotos-dron-subir__lista {
    margin-top: 1rem;
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.ag-fotos-dron-subir__item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.75rem;
    border: 1px solid var(--color-border);
    border-radius: 0.25rem;
    background-color: var(--color-bg);
}

.ag-fotos-dron-subir__item-nombre {
    flex: 1;
    font-size: 0.875rem;
    color: var(--color-text);
    word-break: break-all;
}

.ag-fotos-dron-subir__item-estado {
    margin-left: 1rem;
    font-size: 0.875rem;
    color: var(--color-text-secondary);
}

.ag-fotos-dron-subir__item--exito .ag-fotos-dron-subir__item-estado {
    color: var(--color-success);
}

.ag-fotos-dron-subir__item--error .ag-fotos-dron-subir__item-estado {
    color: var(--color-danger);
}
</style>
@endif
