// Todo modal de Bootstrap se cuelga de `<body>` al abrirse.
//
// Bootstrap agrega el fondo oscuro (`.modal-backdrop`) como hijo de `<body>`. Si
// el modal nace dentro de un contexto de apilamiento (la columna lateral de las
// fichas, `.ag-form-layout__aside`, es `position: sticky`), su `z-index` solo
// compite ahí adentro y el fondo lo tapa entero: no se puede usar ni el modal ni
// la página. Colgarlo de `<body>` lo compara siempre contra el fondo.
//
// Los campos de un modal se asocian a su formulario con el atributo `form` (ver
// molecules/confirm-modal), así que moverlo no los separa de lo que envían.
document.addEventListener('show.bs.modal', (evento) => {
    const modal = evento.target;
    if (modal.parentElement !== document.body) {
        document.body.append(modal);
    }
});
