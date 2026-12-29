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
    const FORMATO = 'application/x-ag-legal';
    let siguiente = Date.now();
    const pasado = [];
    const futuro = [];
    let grupo = null;
    let momento = 0;
    let previoSnap = null;
    let porPuntero = false;
    const barra = raiz.querySelector('[data-editor-legal-barra]');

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

    const contarMarcas = (texto) => texto.match(patron)?.length ?? 0;

    function editable(etiqueta, texto, nombre, alCambiar, partirEn = {}) {
        const nodo = el(etiqueta, 'ag-editor-legal__texto');
        nodo.contentEditable = 'true';
        nodo.setAttribute('role', 'textbox');
        nodo.setAttribute('aria-label', nombre);
        nodo.dataset.vacio = nombre;
        pintar(nodo, texto);
        let previo = leer(nodo);
        nodo.releer = () => { previo = leer(nodo); };

        // Escribir se agrupa por pausa o cambio de bloque; vaciar o borrar un dato automático es su propio paso.
        const cambiado = (propio) => {
            const ahora = leer(nodo);
            const vaciado = !ahora.trim() && previo.trim();
            const sinMarca = contarMarcas(ahora) < contarMarcas(previo);
            if (propio || vaciado || sinMarca || grupo !== nodo || Date.now() - momento > 700) {
                apilar(previoSnap);
            }
            grupo = propio || vaciado || sinMarca ? null : nodo;
            momento = Date.now();
            previo = ahora;
            alCambiar();
            marcarSucio();
            if (vaciado) avisar(t.vaciado.replace(':que', nombre));
            else if (sinMarca) avisar(t.sin_marca);
            else ocultarAviso();
        };

        // Solo texto: ni saltos, ni formato, ni HTML pegado o soltado.
        nodo.addEventListener('beforeinput', (e) => {
            if (e.inputType === 'insertParagraph' || e.inputType === 'insertLineBreak') {
                e.preventDefault();
                partirEn.enter?.(nodo);
            } else if (e.inputType === 'historyUndo' || e.inputType === 'historyRedo') {
                e.preventDefault();
                (e.inputType === 'historyUndo' ? deshacer : rehacer)();
            } else if (e.inputType.startsWith('format')) {
                e.preventDefault();
            } else {
                previoSnap = tomar(nodo);
            }
        });
        nodo.addEventListener('input', () => cambiado(false));
        nodo.addEventListener('keydown', (e) => {
            if (e.key === 'Backspace' && partirEn.unir && alInicio(nodo) && partirEn.unir(nodo)) e.preventDefault();
        });
        // Cambia el texto de la selección y deja el cursor después.
        const reemplazar = (rango, nuevo) => {
            previoSnap = tomar(nodo);
            const molde = el('span');
            pintar(molde, nuevo);
            const ultimo = molde.lastChild;
            rango.deleteContents();
            const trozo = document.createDocumentFragment();
            trozo.append(...molde.childNodes);
            rango.insertNode(trozo);
            if (ultimo) rango.setStartAfter(ultimo);
            rango.collapse(true);
            getSelection().removeAllRanges();
            getSelection().addRange(rango);
            cambiado(true);
        };
        nodo.addEventListener('paste', (e) => {
            e.preventDefault();
            const propio = e.clipboardData.getData(FORMATO);
            const plano = e.clipboardData.getData('text/plain').replace(/\s*[\r\n]+\s*/g, ' ').replace(/\t/g, ' ');
            nodo.focus();
            const pegado = propio || plano;
            if (!pegado || !getSelection().rangeCount) return;
            reemplazar(getSelection().getRangeAt(0), pegado);
        });
        nodo.addEventListener('drop', (e) => e.preventDefault());
        const copiar = (e) => {
            const seleccion = getSelection();
            if (!seleccion.rangeCount || seleccion.isCollapsed) return;
            const rango = seleccion.getRangeAt(0).cloneRange();
            const marcaDe = (n) => (n.nodeType === Node.TEXT_NODE ? n.parentElement : n).closest?.('[data-marca]');
            if (marcaDe(rango.startContainer)) rango.setStartBefore(marcaDe(rango.startContainer));
            if (marcaDe(rango.endContainer)) rango.setEndAfter(marcaDe(rango.endContainer));
            const trozo = rango.cloneContents();
            e.preventDefault();
            e.clipboardData.setData('text/plain', trozo.textContent);
            e.clipboardData.setData(FORMATO, leer(trozo));
            if (e.type === 'cut') reemplazar(rango, '');
        };
        nodo.addEventListener('copy', copiar);
        nodo.addEventListener('cut', copiar);
        return nodo;
    }

    // ¿El cursor está al principio del texto?
    function alInicio(nodo) {
        const seleccion = getSelection();
        if (!seleccion.rangeCount || !seleccion.isCollapsed) return false;
        const rango = document.createRange();
        rango.selectNodeContents(nodo);
        rango.setEnd(seleccion.anchorNode, seleccion.anchorOffset);
        return leer(rango.cloneContents()) === '';
    }

    function ponerCursor(nodo, despuesDe) {
        nodo.focus();
        const rango = document.createRange();
        if (despuesDe) rango.setStartAfter(despuesDe);
        else rango.setStart(nodo, 0);
        rango.collapse(true);
        getSelection().removeAllRanges();
        getSelection().addRange(rango);
    }

    // ---------- Un solo historial: fotos del documento completo antes de cada operación ----------
    const editables = () => [...formulario.querySelectorAll('.ag-editor-legal__hoja [contenteditable=true]')];
    const CAMPOS = ['parrafos', 'items', 'preguntas', 'parrafos_finales'];

    function fotoCampo(envoltura) {
        const campo = envoltura.querySelector('input, textarea');
        const caja = envoltura.nextElementSibling;
        const elementos = [...caja.querySelectorAll('.ag-editor-legal__elemento')].map((e) => {
            const textos = [...e.querySelectorAll('[contenteditable=true]')];
            return { t: textos.map(leer), p: textos[0].dataset.pegado ?? '' };
        });
        const titular = caja.matches('.ag-editor-legal__encabezado') ? leer(caja.querySelector('[contenteditable]')) : null;
        return { v: campo.value, e: elementos, h: titular, err: envoltura.dataset.error ?? '' };
    }

    // `afectado` es el bloque donde queda el cursor al volver a esta foto.
    function tomar(afectado = document.activeElement) {
        const nodos = editables();
        const nodo = afectado?.matches?.('[contenteditable=true]') ? afectado : afectado?.querySelector?.('[contenteditable=true]');
        const indice = nodos.indexOf(nodo);
        let cursor = null;
        const seleccion = getSelection();
        if (indice >= 0 && seleccion.rangeCount && nodo.contains(seleccion.anchorNode)) {
            const rango = document.createRange();
            rango.selectNodeContents(nodo);
            rango.setEnd(seleccion.anchorNode, seleccion.anchorOffset);
            cursor = leer(rango.cloneContents()).length;
        }
        const documento = JSON.stringify({
            titulo: fotoCampo(campoDe(hoja, 'titulo')),
            introduccion: fotoCampo(campoDe(hoja, 'introduccion')),
            pestana: formulario.querySelector('[name="titulo_pestana"]').value,
            secciones: [...lista.querySelectorAll(':scope > [data-editor-legal-seccion]')].map((s) => ({
                k: s.dataset.clave,
                c: s.querySelector('[data-condicionales]').value,
                titulo: fotoCampo(campoDe(s, 'titulo')),
                ...Object.fromEntries(CAMPOS.map((n) => [n, fotoCampo(campoDe(s, n))])),
            })),
        });
        return { documento, indice, cursor };
    }

    const botonAtras = raiz.querySelector('[data-editor-legal-atras]');
    const botonAdelante = raiz.querySelector('[data-editor-legal-adelante]');
    const botones = () => {
        botonAtras.disabled = pasado.length === 0;
        botonAdelante.disabled = futuro.length === 0;
    };

    function apilar(foto) {
        if (!foto) return;
        pasado.push(foto);
        futuro.length = 0;
        botones();
    }

    // Antes de una operación que no es escribir.
    function antes(afectado) {
        grupo = null;
        ocultarAviso();
        apilar(tomar(afectado));
    }

    function ocultarAviso() {
        cajaDeshacer.hidden = true;
    }

    function avisar(mensaje) {
        cajaDeshacer.querySelector('span').textContent = mensaje;
        cajaDeshacer.hidden = false;
        anunciar(mensaje);
    }

    function restaurar(foto) {
        const d = JSON.parse(foto.documento);
        const contenedor = raiz.closest('.ag-panel__content') ?? document.scrollingElement;
        const arriba = contenedor.scrollTop;
        const poner = (envoltura, dato, tipo) => {
            envoltura.querySelector('input, textarea').value = dato.v;
            envoltura.dataset.error = dato.err;
            const caja = envoltura.nextElementSibling;
            if (caja.matches('.ag-editor-legal__encabezado')) {
                const nodo = caja.querySelector('[contenteditable]');
                pintar(nodo, dato.h);
                nodo.releer();
            } else if (tipo) {
                caja.rellenar(dato.e);
            }
        };
        poner(campoDe(hoja, 'titulo'), d.titulo);
        poner(campoDe(hoja, 'introduccion'), d.introduccion, true);
        formulario.querySelector('[name="titulo_pestana"]').value = d.pestana;

        const actuales = new Map([...lista.querySelectorAll(':scope > [data-editor-legal-seccion]')].map((s) => [s.dataset.clave, s]));
        lista.replaceChildren(...d.secciones.map((s) => {
            let seccion = actuales.get(s.k);
            if (!seccion) {
                seccion = moldeDeSeccion(s.k);
                lista.append(seccion);
                prepararSeccion(seccion);
            }
            seccion.querySelector('[data-condicionales]').value = s.c;
            poner(campoDe(seccion, 'titulo'), s.titulo);
            CAMPOS.forEach((n) => poner(campoDe(seccion, n), s[n], true));
            return seccion;
        }));

        contenedor.scrollTop = arriba;
        const nodo = editables()[foto.indice];
        if (nodo) {
            nodo.focus({ preventScroll: true });
            ponerEn(nodo, foto.cursor);
            nodo.scrollIntoView({ block: 'nearest' });
        }
        grupo = null;
        ocultarAviso();
        marcarSucio();
    }

    // Cursor a `posicionTexto` caracteres del texto guardado (una etiqueta cuenta lo que mide su marcador).
    function ponerEn(nodo, posicionTexto) {
        const rango = document.createRange();
        rango.selectNodeContents(nodo);
        rango.collapse(false);
        if (posicionTexto !== null) {
            let resta = posicionTexto;
            for (const hijo of nodo.childNodes) {
                const largo = hijo.dataset?.marca?.length ?? hijo.textContent.length;
                if (resta <= largo) {
                    if (hijo.nodeType === Node.TEXT_NODE) rango.setStart(hijo, resta);
                    else if (resta === 0) rango.setStartBefore(hijo);
                    else rango.setStartAfter(hijo);
                    rango.collapse(true);
                    break;
                }
                resta -= largo;
            }
        }
        getSelection().removeAllRanges();
        getSelection().addRange(rango);
    }

    function viajar(desde, hacia, mensaje) {
        const actual = tomar();
        let foto = desde.pop();
        // Un paso que no cambió nada se salta.
        while (foto && foto.documento === actual.documento) foto = desde.pop();
        botones();
        if (!foto) return;
        hacia.push({ documento: actual.documento, indice: foto.indice, cursor: foto.cursor });
        restaurar(foto);
        botones();
        anunciar(mensaje);
    }

    const deshacer = () => viajar(pasado, futuro, t.restaurado);
    const rehacer = () => viajar(futuro, pasado, t.rehecho);

    botonAtras.addEventListener('click', deshacer);
    botonAdelante.addEventListener('click', rehacer);
    cajaDeshacer.querySelector('button').addEventListener('click', deshacer);
    document.addEventListener('keydown', (e) => {
        const tecla = e.key.toLowerCase();
        if (!(e.ctrlKey || e.metaKey) || e.altKey || (tecla !== 'z' && tecla !== 'y') || raiz.querySelector('dialog[open]')) return;
        e.preventDefault();
        (tecla === 'y' || e.shiftKey ? rehacer : deshacer)();
    });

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
        antes(nodo);
        nodo.parentElement.insertBefore(nodo, sentido < 0 ? otro : otro.nextElementSibling);
        foco?.focus();
        posicion(nodo, que);
        cambio();
        marcarSucio();
    }

    function quitar(nodo, que, cambio) {
        antes(nodo);
        nodo.remove();
        cambio();
        marcarSucio();
        avisar(t.quitado.replace(':que', que));
        cajaDeshacer.querySelector('button').focus({ preventScroll: true });
    }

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
            const siguienteAntes = nodo.nextElementSibling;
            const antes = [...padre.children].indexOf(nodo);
            const contenedor = nodo.closest('.ag-panel__content') ?? document.scrollingElement;
            const inicio = { x: e.clientX, y: e.clientY };
            let { clientX: x, clientY: y } = e;
            let reloj = null;

            const colocar = () => {
                const otros = [...padre.children].filter((h) => h !== nodo);
                const destino = otros.find((h) => {
                    const r = h.getBoundingClientRect();
                    return y < r.top + r.height / 2;
                }) ?? null;
                if (nodo.nextElementSibling !== destino) padre.insertBefore(nodo, destino);
            };
            // Recién al mover se pliegan las secciones, sin que el asa se vaya de debajo del puntero.
            let fotoPrevia = null;
            const empezar = () => {
                fotoPrevia = tomar(nodo);
                nodo.classList.add('ag-editor-legal--arrastrando');
                if (nodo.matches('[data-editor-legal-seccion]')) {
                    const arriba = asa.getBoundingClientRect().top;
                    lista.classList.add('ag-editor-legal__lista--plegada');
                    contenedor.scrollTop += asa.getBoundingClientRect().top - arriba;
                    const resto = arriba - asa.getBoundingClientRect().top;
                    if (resto > 1) lista.style.paddingBlockStart = `${resto}px`;
                }
                reloj = setInterval(() => {
                    if (y < 170) contenedor.scrollBy(0, -14);
                    else if (y > window.innerHeight - 90) contenedor.scrollBy(0, 14);
                    else return;
                    colocar();
                }, 16);
            };
            const alMover = (ev) => {
                x = ev.clientX;
                y = ev.clientY;
                if (!reloj && Math.hypot(x - inicio.x, y - inicio.y) < 6) return;
                if (!reloj) empezar();
                colocar();
            };
            const terminar = (cancelado) => {
                window.removeEventListener('pointermove', alMover);
                window.removeEventListener('pointerup', soltar);
                window.removeEventListener('pointercancel', cancelar);
                window.removeEventListener('keydown', escape);
                if (!reloj) return;
                clearInterval(reloj);
                const r = padre.getBoundingClientRect();
                const fuera = x < r.left - 30 || x > r.right + 30 || y < r.top - 60 || y > r.bottom + 60
                    || x < 0 || y < 0 || x > window.innerWidth || y > window.innerHeight;
                if (cancelado || fuera) padre.insertBefore(nodo, siguienteAntes);
                const arriba = asa.getBoundingClientRect().top;
                nodo.classList.remove('ag-editor-legal--arrastrando');
                lista.classList.remove('ag-editor-legal__lista--plegada');
                lista.style.paddingBlockStart = '';
                contenedor.scrollTop += asa.getBoundingClientRect().top - arriba;
                asa.focus({ preventScroll: true });
                if ([...padre.children].indexOf(nodo) !== antes) {
                    grupo = null;
                    ocultarAviso();
                    apilar(fotoPrevia);
                    posicion(nodo, que);
                    cambio();
                    marcarSucio();
                }
            };
            const soltar = (ev) => { x = ev.clientX; y = ev.clientY; terminar(false); };
            const cancelar = () => terminar(true);
            const escape = (ev) => { if (ev.key === 'Escape') terminar(true); };
            window.addEventListener('pointermove', alMover);
            window.addEventListener('pointerup', soltar);
            window.addEventListener('pointercancel', cancelar);
            window.addEventListener('keydown', escape);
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
            cuerpo: (dato, cambio, partirEn) => editable('p', dato ?? '', t.parrafo, cambio, partirEn),
        },
        items: {
            que: t.item,
            partir: lineas,
            unir: (els) => els.map((e) => leer(e.querySelector('[contenteditable=true]')).trim()).filter(Boolean).join('\n'),
            cuerpo: (dato, cambio, partirEn) => editable('div', dato ?? '', t.item, cambio, partirEn),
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
        const texto = (elemento) => elemento.querySelector('[contenteditable=true]');
        const partirEn = tipo === 'preguntas' ? {} : {
            enter(nodo) {
                const seleccion = getSelection();
                if (!seleccion.rangeCount) return;
                const rango = seleccion.getRangeAt(0);
                const conSeleccion = !rango.collapsed;
                antes(nodo);
                rango.deleteContents();
                rango.setEnd(nodo, nodo.childNodes.length);
                const cola = leer(rango.extractContents());
                const elemento = nodo.closest('.ag-editor-legal__elemento');
                const nuevo = crear(cola);
                elemento.after(nuevo);
                // Si el corte fue dentro de una palabra, al unir sin haber tocado nada no se agrega espacio.
                const cabeza = leer(nodo);
                if (/\p{L}|\p{N}/u.test(cabeza.slice(-1)) && /\p{L}|\p{N}/u.test(cola.charAt(0)) && !conSeleccion) {
                    texto(nuevo).dataset.pegado = `${cabeza}\u0001${cola}`;
                }
                nodo.releer();
                cambio();
                marcarSucio();
                ponerCursor(texto(nuevo));
                if (conSeleccion) avisar(t.seleccion_quitada);
            },
            unir(nodo) {
                const elemento = nodo.closest('.ag-editor-legal__elemento');
                const anterior = elemento.previousElementSibling;
                if (!anterior) return false;
                const destino = texto(anterior);
                const a = leer(destino);
                const b = leer(nodo);
                antes(nodo);
                const espacio = a && b && !/\s$/.test(a) && !/^(\s|[,.;!?)\]»])/.test(b) && nodo.dataset.pegado !== `${a}\u0001${b}` ? ' ' : '';
                pintar(destino, a);
                const corte = destino.lastChild;
                const cola = el('span');
                pintar(cola, espacio + b);
                destino.append(...cola.childNodes);
                destino.releer();
                elemento.remove();
                cambio();
                marcarSucio();
                ponerCursor(destino, corte);
                return true;
            },
        };
        const crear = (dato) => {
            const elemento = el('div', 'ag-editor-legal__elemento');
            elemento.append(def.cuerpo(dato, cambio, partirEn), herramientas(elemento, def.que, cambio));
            return elemento;
        };
        def.partir(campo.value).forEach((dato) => elementos.append(crear(dato)));
        caja.rellenar = (fotos) => {
            elementos.replaceChildren(...fotos.map((f) => {
                const dato = tipo === 'preguntas' ? { pregunta: f.t[0], respuesta: f.t[1], enlace: f.t.length > 2 ? f.t[2] : null } : f.t[0];
                const elemento = crear(dato);
                // Un enlace que se dejó vacío conserva su casilla.
                if (f.t.length > 2 && !f.t[2]) {
                    texto(elemento).parentElement.append(editable('p', '', t.enlace, cambio));
                }
                if (f.p) texto(elemento).dataset.pegado = f.p;
                return elemento;
            }));
        };
        const agregar = el('button', 'ag-editor-legal__agregar', `+ ${textoBoton}`);
        agregar.type = 'button';
        agregar.addEventListener('click', () => {
            antes(elementos.lastElementChild);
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

    function moldeDeSeccion(clave) {
        const molde = el('div');
        molde.innerHTML = plantilla.innerHTML.replaceAll('__INDICE__', clave);
        return molde.querySelector('[data-editor-legal-seccion]');
    }

    function insertarSeccion(antesDe) {
        antes(antesDe);
        const seccion = moldeDeSeccion(`n${siguiente++}`);
        lista.insertBefore(seccion, antesDe);
        prepararSeccion(seccion);
        seccion.querySelector('[contenteditable=true]').focus();
        anunciar(t.agregado.replace(':que', t.seccion));
        marcarSucio();
    }

    function prepararSeccion(seccion) {
        seccion.dataset.clave = seccion.querySelector('[data-condicionales]').name.match(/secciones\[([^\]]*)\]/)[1];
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
    const pestana = formulario.querySelector('[name="titulo_pestana"]');
    pestana.addEventListener('beforeinput', () => { previoSnap = tomar(); });
    pestana.addEventListener('input', () => {
        if (grupo !== pestana || Date.now() - momento > 700) apilar(previoSnap);
        grupo = pestana;
        momento = Date.now();
        ocultarAviso();
        marcarSucio();
    });
    if (formulario.dataset.sinGuardar === '1') marcarSucio();

    // Antes de salir de la página se comprueba la sesión: si venció, no se envía y no se pierde nada.
    const avisoSesion = raiz.querySelector('[data-editor-legal-sesion]');
    const textoSesion = avisoSesion.querySelector('[data-sesion-texto]');
    const textoVencida = textoSesion.textContent;
    async function sesionViva() {
        let sinPermiso = false;
        try {
            const r = await fetch(formulario.dataset.urlSesion, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            sinPermiso = r.status === 403;
            const { token } = await r.json();
            if (!r.ok || !token) throw new Error();
            raiz.querySelectorAll('input[name="_token"]').forEach((i) => { i.value = token; });
            avisoSesion.hidden = true;
            return true;
        } catch {
            textoSesion.textContent = sinPermiso ? t.sin_permiso : textoVencida;
            avisoSesion.querySelector('a').hidden = sinPermiso;
            avisoSesion.hidden = false;
            avisoSesion.scrollIntoView({ block: 'center' });
            return false;
        }
    }
    // Un envío a la vez: el doble clic no manda dos.
    const envios = () => raiz.querySelectorAll('button[form="ag-editor-legal-form"], [data-publicar-confirmar]');
    const enviarConSesion = (f) => f.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (enviando) return;
        enviando = true;
        envios().forEach((b) => { b.disabled = true; });
        if (!(await sesionViva())) {
            enviando = false;
            envios().forEach((b) => { b.disabled = false; });
            f.closest('dialog')?.close();
            return;
        }
        f.submit();
    });
    enviarConSesion(formulario);
    raiz.querySelectorAll('[data-editor-legal-dialogo-publicar] form').forEach(enviarConSesion);
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        enviando = false;
        envios().forEach((b) => { b.disabled = false; });
    });

    // El foco nunca queda debajo de la barra fija.
    // Con puntero no se desplaza: movería lo que se está por tocar.
    window.addEventListener('pointerdown', () => { porPuntero = true; }, true);
    ['pointerup', 'pointercancel'].forEach((n) => window.addEventListener(n, () => setTimeout(() => { porPuntero = false; }), true));
    raiz.addEventListener('focusin', (e) => {
        if (porPuntero || barra.contains(e.target) || e.target.closest('dialog') || raiz.querySelector('.ag-editor-legal--arrastrando')) return;
        requestAnimationFrame(() => {
            const tapado = barra.getBoundingClientRect().bottom + 8 - e.target.getBoundingClientRect().top;
            const contenedor = raiz.closest('.ag-panel__content');
            if (tapado > 0 && contenedor) contenedor.scrollTop -= tapado;
        });
    });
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
        if (!(await sesionViva())) return;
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
