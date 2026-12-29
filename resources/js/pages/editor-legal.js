// Editor visual de los documentos legales (Panel › Organización › Legal).
// El formulario de campos que pinta el servidor es lo que se envía: este script
// lo oculta, dibuja el documento encima y escribe en cada campo solo cuando la
// persona toca ese texto. Lo que no se toca viaja tal como llegó.
// Todos los textos llegan por data-textos desde el Blade.

const form = document.querySelector('[data-ag-editor-legal]');
if (form) {
    iniciar(form);
}

function iniciar(formulario) {
    const t = JSON.parse(formulario.dataset.textos);
    const marcas = JSON.parse(formulario.dataset.marcas);
    const valores = JSON.parse(formulario.dataset.valores);
    const raiz = formulario.closest('.ag-legal');
    const lista = formulario.querySelector('[data-editor-legal-lista]');
    const plantilla = formulario.querySelector('template[data-editor-legal-plantilla]');
    const estado = raiz.querySelector('[data-editor-legal-estado]');
    const anuncio = raiz.querySelector('[data-editor-legal-anuncio]');
    const cajaDeshacer = raiz.querySelector('[data-editor-legal-deshacer]');
    const patron = new RegExp(`(${[...Object.keys(marcas), ':valor'].sort((a, b) => b.length - a.length).join('|')})`, 'g');
    let sucio = false;
    let enviando = false;
    let siguiente = Date.now();
    let restaurar = null;

    const el = (etiqueta, clase, texto) => {
        const nodo = document.createElement(etiqueta);
        if (clase) nodo.className = clase;
        if (texto !== undefined) nodo.textContent = texto;
        return nodo;
    };
    const anunciar = (texto) => { anuncio.textContent = texto; };
    const marcarSucio = () => {
        sucio = true;
        estado.textContent = t.sin_guardar;
        estado.classList.add('ag-legal__estado--pendiente');
    };

    // ---------- Texto editable con etiquetas ----------
    function pintar(nodo, texto, valor) {
        nodo.textContent = '';
        texto.split(patron).forEach((parte, i) => {
            if (i % 2 === 0) {
                if (parte) nodo.append(parte);
                return;
            }
            const real = parte === ':valor' ? valor : marcas[parte];
            const chip = el('span', 'ag-editor-legal__marca', real || `${parte.slice(1)} (${t.sin_dato})`);
            chip.contentEditable = 'false';
            chip.dataset.marca = parte;
            chip.title = parte;
            nodo.append(chip);
        });
    }

    function leer(nodo) {
        let texto = '';
        nodo.childNodes.forEach((hijo) => {
            if (hijo.nodeType === Node.TEXT_NODE) texto += hijo.textContent;
            else if (hijo.dataset?.marca) texto += hijo.dataset.marca;
            else if (hijo.nodeName !== 'BR') texto += leer(hijo);
        });
        return texto.replace(/\u00a0/g, ' ').replace(/[\r\n]+/g, ' ');
    }

    function editable(etiqueta, texto, nombre, alCambiar) {
        const nodo = el(etiqueta, 'ag-editor-legal__texto');
        nodo.contentEditable = 'true';
        nodo.setAttribute('role', 'textbox');
        nodo.setAttribute('aria-label', nombre);
        nodo.dataset.vacio = nombre;
        pintar(nodo, texto);
        nodo.addEventListener('input', () => { alCambiar(); marcarSucio(); });
        // Solo texto: ni saltos, ni formato, ni HTML pegado o soltado.
        nodo.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
        nodo.addEventListener('beforeinput', (e) => { if (e.inputType.startsWith('format')) e.preventDefault(); });
        const insertar = (e, datos) => {
            e.preventDefault();
            const plano = (datos?.getData('text/plain') ?? '').replace(/\s*[\r\n]+\s*/g, ' ').replace(/\t/g, ' ');
            nodo.focus();
            document.execCommand('insertText', false, plano);
        };
        nodo.addEventListener('paste', (e) => insertar(e, e.clipboardData));
        nodo.addEventListener('drop', (e) => e.preventDefault());
        return nodo;
    }

    // ---------- Botones, mover, quitar ----------
    function boton(icono, nombre, clase = '') {
        const b = el('button', `ag-editor-legal__boton ${clase}`);
        b.type = 'button';
        b.setAttribute('aria-label', nombre);
        b.title = nombre;
        const i = el('span', 'material-symbols-rounded', icono);
        i.setAttribute('aria-hidden', 'true');
        b.append(i);
        return b;
    }

    const posicion = (nodo, que) => {
        const hermanos = [...nodo.parentElement.children];
        anunciar(t.movido.replace(':que', que).replace(':posicion', hermanos.indexOf(nodo) + 1).replace(':total', hermanos.length));
    };

    function mover(nodo, sentido, que, cambio) {
        const otro = sentido < 0 ? nodo.previousElementSibling : nodo.nextElementSibling;
        if (!otro) return;
        const foco = document.activeElement;
        nodo.parentElement.insertBefore(nodo, sentido < 0 ? otro : otro.nextElementSibling);
        foco?.focus();
        posicion(nodo, que);
        cambio();
        marcarSucio();
    }

    function quitar(nodo, que, cambio) {
        const padre = nodo.parentElement;
        const despues = nodo.nextElementSibling;
        nodo.remove();
        cambio();
        marcarSucio();
        restaurar = () => {
            padre.insertBefore(nodo, despues?.parentElement === padre ? despues : null);
            cambio();
            marcarSucio();
            nodo.querySelector('[contenteditable=true]')?.focus();
            anunciar(t.restaurado);
        };
        cajaDeshacer.querySelector('span').textContent = t.quitado.replace(':que', que);
        cajaDeshacer.hidden = false;
        anunciar(t.quitado.replace(':que', que));
        cajaDeshacer.querySelector('button').focus();
    }

    cajaDeshacer.querySelector('button').addEventListener('click', () => {
        cajaDeshacer.hidden = true;
        restaurar?.();
        restaurar = null;
    });

    // Arrastre con ratón, dedo o lápiz (Pointer Events), y flechas sobre el asa.
    function arrastrable(asa, nodo, que, cambio) {
        asa.addEventListener('keydown', (e) => {
            if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
            e.preventDefault();
            mover(nodo, e.key === 'ArrowUp' ? -1 : 1, que, cambio);
        });
        asa.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) return;
            e.preventDefault();
            const padre = nodo.parentElement;
            const antes = [...padre.children].indexOf(nodo);
            let y = e.clientY;
            nodo.classList.add('ag-editor-legal--arrastrando');
            if (nodo.matches('[data-editor-legal-seccion]')) lista.classList.add('ag-editor-legal__lista--plegada');
            asa.scrollIntoView({ block: 'nearest' });

            const colocar = () => {
                const otros = [...padre.children].filter((h) => h !== nodo);
                const destino = otros.find((h) => {
                    const r = h.getBoundingClientRect();
                    return y < r.top + r.height / 2;
                }) ?? null;
                if (nodo.nextElementSibling !== destino) padre.insertBefore(nodo, destino);
            };
            const contenedor = nodo.closest('.ag-panel__content') ?? document.scrollingElement;
            const reloj = setInterval(() => {
                if (y < 170) contenedor.scrollBy(0, -14);
                else if (y > window.innerHeight - 90) contenedor.scrollBy(0, 14);
                else return;
                colocar();
            }, 16);
            const alMover = (ev) => { y = ev.clientY; colocar(); };
            const fin = () => {
                clearInterval(reloj);
                window.removeEventListener('pointermove', alMover);
                window.removeEventListener('pointerup', fin);
                window.removeEventListener('pointercancel', fin);
                nodo.classList.remove('ag-editor-legal--arrastrando');
                lista.classList.remove('ag-editor-legal__lista--plegada');
                asa.focus({ preventScroll: true });
                asa.scrollIntoView({ block: 'center' });
                if ([...padre.children].indexOf(nodo) !== antes) {
                    posicion(nodo, que);
                    cambio();
                    marcarSucio();
                }
            };
            window.addEventListener('pointermove', alMover);
            window.addEventListener('pointerup', fin);
            window.addEventListener('pointercancel', fin);
        });
    }

    function herramientas(nodo, que, cambio) {
        const barra = el('div', 'ag-editor-legal__herramientas');
        const asa = boton('drag_indicator', `${que}: ${t.arrastrar}`, 'ag-editor-legal__asa');
        const subir = boton('arrow_upward', `${t.subir}: ${que}`);
        const bajar = boton('arrow_downward', `${t.bajar}: ${que}`);
        const borrar = boton('delete', `${t.quitar}: ${que}`);
        subir.addEventListener('click', () => mover(nodo, -1, que, cambio));
        bajar.addEventListener('click', () => mover(nodo, 1, que, cambio));
        borrar.addEventListener('click', () => quitar(nodo, que, cambio));
        arrastrable(asa, nodo, que, cambio);
        barra.append(asa, subir, bajar, borrar);
        return barra;
    }

    // ---------- Zonas: párrafos, lista y preguntas ----------
    const bloques = (texto) => texto.replace(/\r\n/g, '\n').trim().split(/\n[ \t]*\n/).map((b) => b.trim()).filter(Boolean);
    const lineas = (texto) => texto.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);

    const TIPOS = {
        parrafos: {
            que: t.parrafo,
            partir: (v) => bloques(v).map((b) => b.replace(/\s*\n\s*/g, ' ')),
            unir: (els) => els.map((e) => leer(e.querySelector('[contenteditable=true]')).trim()).filter(Boolean).join('\n\n'),
            cuerpo: (dato, cambio) => editable('p', dato ?? '', t.parrafo, cambio),
        },
        items: {
            que: t.item,
            partir: lineas,
            unir: (els) => els.map((e) => leer(e.querySelector('[contenteditable=true]')).trim()).filter(Boolean).join('\n'),
            cuerpo: (dato, cambio) => editable('div', dato ?? '', t.item, cambio),
        },
        preguntas: {
            que: t.pregunta,
            partir: (v) => bloques(v).map((b) => {
                const l = lineas(b);
                const enlace = l.length && l[l.length - 1].startsWith('→') ? l.pop().slice(1).trim() : null;
                return { pregunta: l.shift() ?? '', respuesta: l.join(' '), enlace };
            }),
            unir: (els) => els.map((e) => {
                const [p, r, a] = [...e.querySelectorAll('[contenteditable=true]')].map((n) => leer(n).trim());
                const partes = [p, r, a ? `→ ${a}` : ''].filter(Boolean);
                return partes.join('\n');
            }).filter(Boolean).join('\n\n'),
            cuerpo: (dato, cambio) => {
                const caja = el('div', 'ag-editor-legal__pregunta');
                caja.append(
                    editable('p', dato?.pregunta ?? '', t.pregunta, cambio),
                    editable('p', dato?.respuesta ?? '', t.respuesta, cambio),
                );
                if (dato?.enlace) caja.append(editable('p', dato.enlace, t.enlace, cambio));
                return caja;
            },
        },
    };

    function zona(envoltura, tipo, textoBoton) {
        const def = TIPOS[tipo];
        const campo = envoltura.querySelector('textarea');
        const caja = el('div', `ag-editor-legal__zona ag-editor-legal__zona--${tipo}`);
        const elementos = el('div', 'ag-editor-legal__elementos');
        const cambio = () => { campo.value = def.unir([...elementos.children]); };
        const crear = (dato) => {
            const elemento = el('div', 'ag-editor-legal__elemento');
            elemento.append(def.cuerpo(dato, cambio), herramientas(elemento, def.que, cambio));
            return elemento;
        };
        def.partir(campo.value).forEach((dato) => elementos.append(crear(dato)));
        const agregar = el('button', 'ag-editor-legal__agregar', `+ ${textoBoton}`);
        agregar.type = 'button';
        agregar.addEventListener('click', () => {
            const nuevo = crear();
            elementos.append(nuevo);
            nuevo.querySelector('[contenteditable=true]').focus();
            anunciar(t.agregado.replace(':que', def.que));
            marcarSucio();
        });
        caja.append(elementos, agregar);
        error(envoltura, caja);
        envoltura.after(caja);
    }

    function error(envoltura, destino) {
        if (!envoltura.dataset.error) return;
        destino.classList.add('ag-editor-legal--con-error');
        const p = el('p', 'ag-editor-legal__nota ag-editor-legal__nota--error', envoltura.dataset.error);
        p.setAttribute('role', 'alert');
        destino.prepend(p);
    }

    function titulo(envoltura, etiqueta, nombre) {
        const campo = envoltura.querySelector('input');
        const nodo = editable(etiqueta, campo.value, nombre, () => { campo.value = leer(nodo).trim(); });
        const caja = el('div', 'ag-editor-legal__encabezado');
        caja.append(nodo);
        error(envoltura, caja);
        envoltura.after(caja);
    }

    const campoDe = (nodo, nombre) => nodo.querySelector(`:scope > [data-campo="${nombre}"]`);

    function insertarSeccion(antesDe) {
        const molde = el('div');
        molde.innerHTML = plantilla.innerHTML.replaceAll('__INDICE__', `n${siguiente++}`);
        const seccion = molde.querySelector('[data-editor-legal-seccion]');
        lista.insertBefore(seccion, antesDe);
        prepararSeccion(seccion);
        seccion.querySelector('[contenteditable=true]').focus();
        anunciar(t.agregado.replace(':que', t.seccion));
        marcarSucio();
    }

    function prepararSeccion(seccion) {
        const cabecera = seccion.querySelector('.ag-editor-legal__seccion-cabecera');
        cabecera.querySelector('.ag-editor-legal__seccion-acciones').replaceWith(herramientas(seccion, t.seccion, () => {}));
        titulo(campoDe(seccion, 'titulo'), 'h2', t.titulo_seccion);
        zona(campoDe(seccion, 'parrafos'), 'parrafos', t.agregar_parrafo);
        zona(campoDe(seccion, 'items'), 'items', t.agregar_item);
        zona(campoDe(seccion, 'preguntas'), 'preguntas', t.agregar_pregunta);
        zona(campoDe(seccion, 'parrafos_finales'), 'parrafos', t.agregar_parrafo_final);

        // Mismo orden que la página pública: párrafos, lista, texto automático, preguntas, finales.
        const zonas = [...seccion.querySelectorAll(':scope > .ag-editor-legal__zona')];
        const [, items, preguntas, finales] = ['parrafos', 'items', 'preguntas', 'parrafos_finales']
            .map((n) => campoDe(seccion, n).nextElementSibling);
        const oculto = seccion.querySelector('[data-condicionales]');
        let condicionales = [];
        try { condicionales = JSON.parse(oculto.value || '[]'); } catch { condicionales = []; }
        if (zonas.length && condicionales.length) {
            const caja = el('div', 'ag-editor-legal__condicional');
            caja.append(el('p', 'ag-editor-legal__nota', t.condicional));
            condicionales.forEach((c) => {
                const p = el('p');
                pintar(p, c.texto, valores[c.si]);
                if (!valores[c.si]) p.append(el('em', '', ` ${t.condicional_oculto}`));
                caja.append(p);
            });
            items.after(caja);
        }
        seccion.append(campoDe(seccion, 'items'), items, ...seccion.querySelectorAll(':scope > .ag-editor-legal__condicional'),
            campoDe(seccion, 'preguntas'), preguntas, campoDe(seccion, 'parrafos_finales'), finales);

        const insertar = el('button', 'ag-editor-legal__agregar ag-editor-legal__insertar', `+ ${t.insertar_seccion}`);
        insertar.type = 'button';
        insertar.addEventListener('click', () => insertarSeccion(seccion));
        seccion.prepend(insertar);
    }

    formulario.noValidate = true;
    raiz.classList.add('ag-legal--visual');
    const hoja = formulario.querySelector('.ag-editor-legal__hoja');
    titulo(campoDe(hoja, 'titulo'), 'h1', t.titulo_documento);
    zona(campoDe(hoja, 'introduccion'), 'parrafos', t.agregar_parrafo);
    lista.querySelectorAll(':scope > [data-editor-legal-seccion]').forEach(prepararSeccion);
    formulario.querySelector('[data-editor-legal-accion="agregar"]').addEventListener('click', () => insertarSeccion(null));
    formulario.querySelector('[name="titulo_pestana"]').addEventListener('input', marcarSucio);
    if (formulario.dataset.sinGuardar === '1') marcarSucio();

    formulario.addEventListener('submit', () => { enviando = true; });
    window.addEventListener('beforeunload', (e) => {
        if (sucio && !enviando) e.preventDefault();
    });

    // ---------- Vista previa ----------
    const previa = raiz.querySelector('[data-editor-legal-dialogo-previa]');
    const marco = previa.querySelector('iframe');
    const fallo = previa.querySelector('[data-previa-error]');
    raiz.querySelector('[data-editor-legal-previa]').addEventListener('click', async () => {
        fallo.hidden = true;
        marco.srcdoc = '';
        previa.showModal();
        try {
            const r = await fetch(formulario.dataset.urlPrevia, {
                method: 'POST',
                body: new FormData(formulario),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!r.ok) {
                const cuerpo = r.status === 422 ? await r.json() : null;
                throw new Error(cuerpo?.message ?? t.previa_error);
            }
            marco.srcdoc = await r.text();
        } catch (e) {
            fallo.textContent = e instanceof TypeError ? t.previa_error : e.message;
            fallo.hidden = false;
        }
    });
    previa.querySelectorAll('[data-ancho]').forEach((b) => b.addEventListener('click', () => {
        previa.classList.toggle('ag-legal__dialogo--telefono', b.dataset.ancho === 'telefono');
        previa.querySelectorAll('[data-ancho]').forEach((o) => o.setAttribute('aria-pressed', String(o === b)));
    }));

    // ---------- Publicar ----------
    const publicar = raiz.querySelector('[data-editor-legal-dialogo-publicar]');
    raiz.querySelector('[data-editor-legal-publicar]')?.addEventListener('click', () => {
        publicar.querySelector('[data-publicar-pendiente]').hidden = !sucio;
        publicar.querySelector('[data-publicar-confirmar]').disabled = sucio;
        publicar.showModal();
    });
    raiz.querySelectorAll('dialog [data-cerrar]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));
}
