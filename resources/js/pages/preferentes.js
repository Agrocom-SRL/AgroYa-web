// Solicitudes preferentes: cuántas opciones hay marcadas y qué pasará con el interruptor al guardar.
// Los textos llegan traducidos en `data-*`; sin este archivo se ve lo que pintó el servidor.
function contar(grupo) {
    const total = grupo.querySelectorAll('input[type="checkbox"]:checked').length;
    const plantilla = total === 0 ? grupo.dataset.ninguna : total === 1 ? grupo.dataset.una : grupo.dataset.varias;

    grupo.querySelector('[data-ag-contador-texto]').textContent = plantilla.replace(':n', total);
}

function estado(interruptor) {
    const igual = interruptor.checked === (interruptor.dataset.agGuardada === '1');

    interruptor.closest('label').querySelector('.ag-switch__label').textContent = igual
        ? interruptor.dataset.agTextoIgual
        : interruptor.dataset.agTextoDistinto;
}

document.addEventListener('change', (evento) => {
    const grupo = evento.target.closest('[data-ag-contador]');

    if (grupo) {
        contar(grupo);
    }

    if (evento.target.matches('[data-ag-guardada]')) {
        estado(evento.target);
    }
});
