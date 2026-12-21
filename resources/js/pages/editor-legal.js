// Editor por secciones de los documentos legales (Panel › Organización › Legal).
// Agrega secciones clonando el <template> que pinta el servidor, las quita y las
// mueve. El índice del `name` solo las hace únicas: el servidor respeta el orden
// del DOM, así que mover una sección no exige reindexar. Los textos llegan por
// data-* desde el Blade.

function iniciar(formulario) {
    const lista = formulario.querySelector('[data-editor-legal-lista]');
    const plantilla = formulario.querySelector('template[data-editor-legal-plantilla]');
    if (!lista || !plantilla) {
        return;
    }

    let siguiente = Date.now();

    formulario.addEventListener('click', (evento) => {
        const boton = evento.target.closest('[data-editor-legal-accion]');
        if (!boton || !formulario.contains(boton)) {
            return;
        }

        const accion = boton.dataset.editorLegalAccion;
        const seccion = boton.closest('[data-editor-legal-seccion]');

        if (accion === 'agregar') {
            const html = plantilla.innerHTML.replaceAll('__INDICE__', `n${siguiente++}`);
            lista.insertAdjacentHTML('beforeend', html);
            lista.lastElementChild?.querySelector('input:not([type=hidden])')?.focus();
        } else if (accion === 'quitar' && seccion) {
            if (window.confirm(formulario.dataset.confirmarQuitar)) {
                seccion.remove();
            }
        } else if (accion === 'subir' && seccion?.previousElementSibling) {
            lista.insertBefore(seccion, seccion.previousElementSibling);
            boton.focus();
        } else if (accion === 'bajar' && seccion?.nextElementSibling) {
            lista.insertBefore(seccion.nextElementSibling, seccion);
            boton.focus();
        }
    });
}

document.querySelectorAll('[data-ag-editor-legal]').forEach(iniciar);
