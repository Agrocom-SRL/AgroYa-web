// Comportamiento del átomo `input` (resources/views/components/atoms/input.blade.php)
// cuando `type="password"`: mostrar/ocultar sin ninguna dependencia (Alpine/
// Livewire todavía no están instalados en el proyecto). Es comportamiento de
// presentación, no lógica de negocio — no valida ni envía nada.

document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-ag-toggle-password]');

    if (!toggle) {
        return;
    }

    const control = toggle.closest('.ag-input__control');
    const field = control?.querySelector('.ag-input__field');

    if (!field) {
        return;
    }

    const isCurrentlyText = field.type === 'text';
    field.type = isCurrentlyText ? 'password' : 'text';

    const icon = toggle.querySelector('.ag-icon');
    if (icon) {
        icon.textContent = isCurrentlyText ? 'visibility' : 'visibility_off';
    }

    toggle.setAttribute('aria-pressed', String(!isCurrentlyText));
    toggle.setAttribute(
        'aria-label',
        isCurrentlyText ? toggle.dataset.labelShow : toggle.dataset.labelHide,
    );
});

// Átomo `textarea` con `masked`: mismo ojo, pero alterna la clase que dibuja los puntos
// (un `<textarea>` no tiene `type="password"`).
document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-ag-toggle-masked]');

    if (!toggle) {
        return;
    }

    const field = toggle.closest('.ag-textarea__control')?.querySelector('.ag-textarea__field');

    if (!field) {
        return;
    }

    const visible = field.classList.toggle('ag-textarea__field--masked') === false;

    const icon = toggle.querySelector('.ag-icon');
    if (icon) {
        icon.textContent = visible ? 'visibility_off' : 'visibility';
    }

    toggle.setAttribute('aria-pressed', String(visible));
    toggle.setAttribute('aria-label', visible ? toggle.dataset.labelHide : toggle.dataset.labelShow);
});
