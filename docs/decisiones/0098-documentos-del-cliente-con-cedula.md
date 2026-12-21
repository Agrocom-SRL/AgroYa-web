# ADR 0098 — Al cliente se le pide la cédula por los dos lados, como al operador

**Estado:** Aceptada · **Fecha:** 2026-12-18 · **Decide:** el dueño · **Enmienda:** ADR 0046 (puntos 13 a 16: documento del cliente «carnet, licencia de conducir o pasaporte») y ADR 0060 · **Referencia:** ADR 0054 y 0070 (cédula del operador por los dos lados, formatos), ADR 0073 (versiones de documentos).

## Contexto

La verificación del cliente pedía una selfie y un `documento_identidad` (carnet, licencia de conducir o pasaporte) en una sola foto, mientras que al operador se le piden la selfie y la cédula por los dos lados (`cedula_anverso` y `cedula_reverso`). La app del operador muestra un «Estado de la cuenta» con cada requisito y la del cliente no tenía con qué armar el mismo. El dueño decidió que en el cliente no se pide licencia ni pasaporte.

## Decisión

1. **Requisitos del cliente:** `selfie`, `cedula_anverso` y `cedula_reverso` (`RequisitosDocumentales::POR_DEFECTO['cliente']`, que toma `proveedores.documentos_requeridos.cliente`), con los mismos formatos y límites que el operador: la selfie solo imagen y tomada con la cámara en el momento; cada lado de la cédula imagen o PDF, hasta 50 MB, tomada con la cámara.
2. **API:** la app sigue usando `PUT /api/verificacion/documento`, ahora con el campo obligatorio `tipo` (`cedula_anverso` o `cedula_reverso`). Es el cambio más chico y coherente: la ruta, el formato multipart, las reglas de versiones (ADR 0073) y la respuesta no cambian, y el campo `tipo` es el mismo que usa el operador en `POST /api/proveedores/documentos`. Cualquier otro valor (`licencia_conducir`, `pasaporte`, `documento_identidad`) o la falta de `tipo` responde `422` con `errors.tipo`.
3. **Estado por requisito:** `GET /api/verificacion` devuelve `documentos_faltantes` con los tipos nuevos y `requisitos`, uno por foto pedida, con su `estado` (`sin_subir`, `pendiente_verificacion`, `aprobado`, `rechazado` con su motivo en `version_actual.motivo_rechazo`, o `vencido`), igual que el operador.
4. **Las cuentas ya aprobadas no pierden nada.** El `documento_identidad` anterior (carnet, licencia o pasaporte) **aprobado y vigente** cubre el anverso y el reverso de la cédula (`RequisitosDocumentales::SUSTITUTOS`, solo para el cliente): no aparecen como faltantes ni como requisitos pendientes, y el documento anterior se lista aprobado y no obligatorio. Uno en revisión o rechazado no cubre nada, así que al cliente pendiente o rechazado se le pide la cédula por los dos lados. La regla vive en el dominio y la usan todos los lectores de faltantes (la app, el panel, el recordatorio y la aprobación), sin depender del estado de la cuenta: en la práctica solo las cuentas que un administrador ya revisó tienen un documento anterior aprobado.
5. **El documento declarado es solo el carnet.** En el registro y en la edición de datos de la persona, el tipo de documento solo puede ser `ci`, para el cliente, el proveedor y el operador: el registro por celular de las dos apps, las altas del panel (cliente, proveedor y operador), `PUT /api/cuenta/datos` y `POST /api/cuenta/datos/solicitudes`. `pasaporte` y `licencia_conducir` responden `422` (`TipoDocumento::aceptadosEnAltas()`, que usa `ReglasDeContacto::tiposDeDocumento()`). El enum `TipoDocumento` los conserva: las personas ya guardadas con ellos no se migran, se siguen leyendo y el panel las muestra tal cual.
6. **Panel:** la ficha del cliente y la cola de documentos muestran «Cédula de identidad (anverso)», «Cédula de identidad (reverso)» y, para lo anterior, «Documento de identidad anterior (carnet, licencia o pasaporte)».

## Consecuencias

- La versión de la app cliente que sube el documento sin `tipo` recibe `422`: la app nueva sube los dos lados y arma el «Estado de la cuenta» con `requisitos`.
- El `documento_identidad` queda en el catálogo solo como histórico: no se sube por la API del cliente.
- El contrato de los registros y de la edición de datos declara `tipo` con el único valor `ci`; las respuestas de lectura siguen admitiendo `pasaporte` y `licencia_conducir` de las personas anteriores.
- Los textos legales (`lang/es/legal.php`) todavía dicen «cédula de identidad, licencia de conducir o pasaporte»: cambiarlos es una versión nueva de los términos y la privacidad, aparte.
