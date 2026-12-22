/*
 * Organism: carga-documentos (resources/views/components/organisms/carga-documentos.blade.php)
 *
 * Cola de carga múltiple de la oficina. Cada archivo se valida en el navegador (peso y formato; el servidor
 * valida de nuevo), muestra su vista previa antes de subirse y viaja en su PROPIA petición (XHR, para tener
 * el progreso por archivo). Un archivo que falla no frena a los demás y se puede reintentar. Todo texto entra
 * con textContent (nunca innerHTML).
 */

const ESTADOS = { LISTO: 'listo', SUBIENDO: 'subiendo', OK: 'ok', ERROR: 'error' };
const CONCURRENCIA = 2;

function extensionDe(nombre) {
    const i = nombre.lastIndexOf('.');
    return i < 0 ? '' : nombre.slice(i + 1).toLowerCase();
}

function elemento(etiqueta, clase, texto) {
    const el = document.createElement(etiqueta);
    if (clase) el.className = clase;
    if (texto !== undefined) el.textContent = texto;
    return el;
}

class CargaDocumentos {
    constructor(raiz) {
        this.raiz = raiz;
        const datos = JSON.parse(raiz.querySelector('[data-carga="datos"]').textContent);
        this.tipos = datos.tipos;
        this.textos = datos.textos;
        this.url = raiz.dataset.url;
        this.sujetoTipo = raiz.dataset.sujetoTipo;
        this.sujetoId = raiz.dataset.sujetoId;
        this.maxBytes = Number(raiz.dataset.maxBytes);
        this.extensiones = raiz.dataset.extensiones.split(',').filter(Boolean);
        this.q = (n) => raiz.querySelector(`[data-carga="${n}"]`);
        this.items = [];
        this.siguiente = 1;
        this.huboExito = false;

        const zona = this.q('zona');
        this.q('entrada').addEventListener('change', (e) => { this.agregar([...e.target.files]); e.target.value = ''; });
        ['dragenter', 'dragover'].forEach((nombre) => zona.addEventListener(nombre, (e) => { e.preventDefault(); zona.classList.add('ag-carga-docs__zona--activa'); }));
        ['dragleave', 'drop'].forEach((nombre) => zona.addEventListener(nombre, (e) => { e.preventDefault(); zona.classList.remove('ag-carga-docs__zona--activa'); }));
        zona.addEventListener('drop', (e) => this.agregar([...(e.dataTransfer?.files ?? [])]));
        this.q('subir-todos').addEventListener('click', () => this.subirTodos());
        this.q('recargar').addEventListener('click', (e) => { e.preventDefault(); window.location.reload(); });

        // Botón plegable
        const btnPlegable = this.q('btn-plegable');
        const contenido = this.raiz.querySelector('#ag-carga-docs-contenido');
        if (btnPlegable && contenido) {
            btnPlegable.addEventListener('click', () => {
                const expanded = btnPlegable.getAttribute('aria-expanded') === 'true';
                btnPlegable.setAttribute('aria-expanded', expanded ? 'false' : 'true');
                contenido.classList.toggle('ag-carga-docs__contenido--plegado');
            });
        }
    }

    // Un archivo que no cumple queda en la cola con su error: la persona ve por qué y puede quitarlo.
    validar(archivo, tipo) {
        if (archivo.size > this.maxBytes) return this.textos.peso_excedido;
        const ext = extensionDe(archivo.name);
        if (!this.extensiones.includes(ext)) return this.textos.formato_no_admitido;
        if (tipo === 'selfie' && ext === 'pdf') return this.textos.selfie_solo_imagen;
        return null;
    }

    agregar(archivos) {
        archivos.forEach((archivo) => {
            const item = { id: this.siguiente++, archivo, tipo: '', estado: ESTADOS.LISTO, avance: 0, mensaje: null, esReemplazo: false };
            item.error = this.validar(archivo, '');
            item.url = archivo.type.startsWith('image/') && !/heic|heif|avif/.test(archivo.type + extensionDe(archivo.name)) ? URL.createObjectURL(archivo) : null;
            this.items.push(item);
        });
        this.pintar();
    }

    quitar(item) {
        if (item.url) URL.revokeObjectURL(item.url);
        this.items = this.items.filter((o) => o !== item);
        this.pintar();
    }

    subirTodos() {
        const tienesTipos = Object.keys(this.tipos).length > 0;
        this.items.filter((i) => i.estado === ESTADOS.LISTO || i.estado === ESTADOS.ERROR).forEach((i) => { if ((tienesTipos ? i.tipo : true) && !i.error) i.estado = 'en-cola'; });
        this.pintar();
        this.bombear();
    }

    bombear() {
        const activos = this.items.filter((i) => i.estado === ESTADOS.SUBIENDO).length;
        const pendientes = this.items.filter((i) => i.estado === 'en-cola');
        pendientes.slice(0, Math.max(0, CONCURRENCIA - activos)).forEach((i) => this.subir(i));
    }

    subir(item) {
        item.estado = ESTADOS.SUBIENDO;
        item.avance = 0;
        item.mensaje = null;
        const datos = new FormData();
        datos.append('sujeto_tipo', this.sujetoTipo);
        datos.append('sujeto_id', this.sujetoId);
        datos.append('tipo', item.tipo);
        datos.append('archivo', item.archivo);
        const xhr = new XMLHttpRequest();
        xhr.open('POST', this.url);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        const token = document.querySelector('meta[name="csrf-token"]')?.content ?? this.raiz.closest('body')?.querySelector('input[name="_token"]')?.value;
        if (token) xhr.setRequestHeader('X-CSRF-TOKEN', token);
        xhr.upload.addEventListener('progress', (e) => {
            if (!e.lengthComputable) return;
            item.avance = Math.round((e.loaded / e.total) * 100);
            this.pintarItem(item);
        });
        const terminar = (ok, mensaje, esReemplazo = false, estadoDocumento = null) => {
            item.estado = ok ? ESTADOS.OK : ESTADOS.ERROR;
            item.mensaje = mensaje;
            item.esReemplazo = esReemplazo;
            item.estadoDocumento = estadoDocumento;
            if (ok) this.huboExito = true;
            this.pintar();
            this.bombear();
        };
        xhr.addEventListener('load', () => {
            let cuerpo = {};
            try { cuerpo = JSON.parse(xhr.responseText); } catch { /* respuesta no JSON */ }
            if (xhr.status >= 200 && xhr.status < 300) return terminar(true, null, Boolean(cuerpo.es_reemplazo), cuerpo.estado);
            if (xhr.status === 422) {
                const detalle = cuerpo.errors ? Object.values(cuerpo.errors).flat()[0] : this.textos.error;
                return terminar(false, detalle);
            }
            if (xhr.status === 413) return terminar(false, this.textos.peso_excedido);
            return terminar(false, this.textos.error);
        });
        xhr.addEventListener('error', () => terminar(false, this.textos.error_red));
        xhr.addEventListener('timeout', () => terminar(false, this.textos.error_red));
        xhr.send(datos);
        this.pintarItem(item);
    }

    reintentar(item) {
        item.estado = 'en-cola';
        this.pintar();
        this.bombear();
    }

    pintar() {
        const cola = this.q('cola');
        cola.replaceChildren();
        this.items.forEach((item) => cola.append(this.crearItem(item)));
        this.q('pie').hidden = this.items.length === 0;
        const tienesTipos = Object.keys(this.tipos).length > 0;
        this.q('subir-todos').disabled = !this.items.some((i) => (i.estado === ESTADOS.LISTO || i.estado === ESTADOS.ERROR) && (tienesTipos ? i.tipo : true) && !i.error);
        this.q('recargar').hidden = !this.huboExito;
    }

    pintarItem(item) {
        const el = this.q('cola').querySelector(`[data-item="${item.id}"]`);
        if (el) el.replaceWith(this.crearItem(item));
    }

    crearItem(item) {
        const li = elemento('li', `ag-carga-docs__item ag-carga-docs__item--${item.estado}`);
        li.dataset.item = item.id;

        const previa = elemento('div', 'ag-carga-docs__previa');
        if (item.url) {
            const img = document.createElement('img');
            img.src = item.url;
            img.alt = '';
            previa.append(img);
        } else {
            previa.append(elemento('span', 'ag-carga-docs__sin-vista', extensionDe(item.archivo.name).toUpperCase() || this.textos.sin_vista));
        }

        const cuerpo = elemento('div', 'ag-carga-docs__cuerpo');
        cuerpo.append(elemento('span', 'ag-carga-docs__nombre', item.archivo.name));

        const editable = item.estado === ESTADOS.LISTO || item.estado === ESTADOS.ERROR;
        const tienesTipos = Object.keys(this.tipos).length > 0;
        if (editable && tienesTipos) {
            const wrapper = elemento('div', 'ag-select ag-carga-docs__requisito');
            const select = document.createElement('select');
            select.className = 'ag-select__native';
            select.setAttribute('aria-label', this.textos.requisito);
            const vacio = new Option(this.textos.sin_requisito, '');
            select.append(vacio);
            Object.entries(this.tipos).forEach(([valor, etiqueta]) => select.append(new Option(etiqueta, valor, false, valor === item.tipo)));
            select.addEventListener('change', () => {
                item.tipo = select.value;
                item.error = this.validar(item.archivo, item.tipo);
                this.pintarItem(item);
                this.pintar();
            });
            wrapper.append(select);
            cuerpo.append(wrapper);
        } else if (!editable && tienesTipos) {
            cuerpo.append(elemento('span', 'ag-carga-docs__requisito-texto', this.tipos[item.tipo] ?? ''));
        }

        const estado = elemento('span', 'ag-carga-docs__estado');
        estado.setAttribute('role', item.estado === ESTADOS.ERROR || item.error ? 'alert' : 'status');
        if (item.estado === ESTADOS.SUBIENDO || item.estado === 'en-cola') {
            const barra = document.createElement('progress');
            barra.className = 'ag-carga-docs__barra';
            barra.max = 100;
            barra.value = item.avance;
            estado.append(barra, elemento('span', null, this.textos.subiendo.replace(':avance', item.avance)));
        } else if (item.estado === ESTADOS.OK) {
            const textoBase = item.esReemplazo ? this.textos.subido_reemplazo : this.textos.subido;
            if (!item.esReemplazo && item.estadoDocumento === 'en_revision' && this.textos.queda_en_revision) {
                estado.textContent = textoBase + ' — ' + this.textos.queda_en_revision;
            } else {
                estado.textContent = textoBase;
            }
        } else if (item.estado === ESTADOS.ERROR) {
            estado.textContent = item.mensaje ?? this.textos.error;
        } else {
            estado.textContent = item.error ?? this.textos.en_cola;
        }
        cuerpo.append(estado);

        const acciones = elemento('div', 'ag-carga-docs__acciones');
        if (item.estado === ESTADOS.ERROR && !item.error) acciones.append(this.boton(this.textos.reintentar, () => this.reintentar(item)));
        if (item.estado !== ESTADOS.SUBIENDO) acciones.append(this.boton(this.textos.quitar, () => this.quitar(item)));

        li.append(previa, cuerpo, acciones);
        return li;
    }

    boton(texto, alClick) {
        const b = elemento('button', 'ag-button ag-button--outline ag-button--sm', texto);
        b.type = 'button';
        b.addEventListener('click', alClick);
        return b;
    }
}

document.querySelectorAll('[data-ag-carga-docs]').forEach((raiz) => new CargaDocumentos(raiz));
