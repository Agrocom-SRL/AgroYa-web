# ADR 0060 — Verificación de identidad del cliente con el mecanismo del proveedor

**Estado:** aceptada, revisable · **Fecha:** 2026-12-08 · **Decide:** el dueño · **Concreta:** ADR 0046 (puntos 13 a 16 y 19) para la cuenta de cliente · **Conserva:** la retención del punto 33 del ADR 0046 y del ADR 0047.

## Contexto

El ADR 0046 decidió que cada cuenta de app sube su propia selfie (tomada con la cámara) y su documento de identidad, que solo ve quien tiene permiso en el panel, y que el administrador aprueba la cuenta con esa verificación o, si comprobó la identidad en persona, la aprueba «verificada por la oficina». La política y `docs/seguridad/autenticacion.md` nombraban `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento`, pero el endpoint no existía: la app `cliente` no tenía cómo subir su verificación y el administrador aprobaba clientes sin ella. El proveedor ya verifica su identidad con `prv_documentos` (selfie y cédula, ADR 0054): disco privado con ruta por objeto, estado `en_revision`, `aprobado` o `rechazado`, cola de revisión con permiso propio y apertura auditada.

## Decisión

1. **Se reutiliza `prv_documentos`**, no se crea `sec_verificaciones`. El cliente es un sujeto más (`sujeto_tipo = cliente`, `sujeto_id` = su ficha de `sol_clientes`) con dos tipos obligatorios: `selfie` y `documento_identidad` (una foto de carnet, licencia de conducir o pasaporte). Mismo disco privado, misma ruta por objeto (`clientes/{id}/documentos/...`), mismo ciclo de estados, misma cola del panel y mismos permisos (`proveedores.documento.ver`, `.revisar`, `.descargar`). `Solicitudes` habla con ese mecanismo solo por los contratos de `Proveedores` (`CargaDocumentos`, `LecturaDocumentos`, `VerificacionDocumental`, `RetiroDeDocumentos`).
2. **API de la cuenta de cliente.** `GET /api/verificacion` (estado), `PUT /api/verificacion/selfie` y `PUT /api/verificacion/documento` (multipart). Solo cuentas de cliente; el alcance sale del token. La respuesta usa los mismos valores que la app ya conoce del proveedor: `siguiente_paso` (`listo`, `subir_documentos`, `en_revision`, `corregir`, `suspendido`, `baja`), `documentos_faltantes`, y cada foto con `estado` y `motivo_rechazo`. El archivo nunca se devuelve.
3. **La selfie informa cuándo se tomó** (`capturada_en`, obligatorio solo en la selfie): el servidor rechaza una captura de hace más de 10 minutos (`verificacion.selfie.maxima_antiguedad_minutos`) o del futuro. No prueba el origen de la imagen: el control real es la revisión humana (ADR 0046, punto 14). Se guarda en `prv_documentos.capturada_en`.
4. **Una foto nueva reemplaza a la que nadie revisó** (la anterior se borra del disco); lo aprobado no se pisa (422) y lo rechazado queda como registro. Una cuenta `rechazada` que completa lo que le faltaba vuelve sola a `pendiente` (reenvío del solicitante, con su aviso a los administradores).
5. **Aprobar al cliente exige su verificación aprobada** (`CambiarEstadoDeCliente::aprobar`, único camino del panel). Sin ella, el administrador solo lo aprueba con el motivo de la comprobación en persona: queda `sol_clientes.verificada_por_oficina_en`, `_por` y `_motivo`, la ficha lo muestra y la API informa `verificada_por_oficina: true` mientras falten sus fotos; la cuenta opera y la app le pide completarlas (ADR 0046, punto 19). Completarlas es lo mismo que subirlas: las revisa un administrador.
6. **Aviso al resolverse.** Aprobar, rechazar o suspender la cuenta ya avisa a la cuenta (`EstadoDeAprobacionCambiado`). Se suma el aviso `verificacion_rechazada` cuando un administrador rechaza una foto concreta, con su motivo, para que la suba de nuevo. Mientras el push no esté integrado (ADR 0059), el aviso se ve en la campana y se consulta por `GET /api/verificacion`; cuando lo esté, este aviso lo recibe el mismo motor sin cambio de contrato.
7. **Retención y eliminación.** Las fotos se conservan mientras exista la cuenta. Al ejecutar la eliminación de la cuenta, `Solicitudes` pide a `Proveedores` retirar los archivos y las filas del cliente, igual que con las del proveedor. El plazo posterior de 12 meses (baja administrativa o antecedentes) o 90 días (eliminación voluntaria) y el registro antifraude del ADR 0047 siguen pendientes de implementar para todas las verificaciones (`docs/gestion/estado-api.md`).
8. **Nunca en logs.** La bitácora registra quién y cuándo, nunca el contenido ni el nombre original del archivo; la respuesta de la API no trae la ruta.

## Alternativas descartadas

- **Tabla `sec_verificaciones` propia (ADR 0046, punto 13):** duplicaba almacenamiento, cola del panel, permisos y retención que el proveedor ya tiene resueltos. Si más adelante se unifica la verificación de las dos cuentas, el cambio es de nombre de tabla, no de contrato.
- **Reutilizar la selfie o el documento de la otra cuenta de la persona:** decidido por el dueño en el ADR 0046 (punto 15): cada cuenta sube lo suyo.
- **Verificación a mano solo por la oficina:** deja a la app sin camino para el cliente que no va a la oficina.

## Consecuencias

- Se agregan `TipoSujeto::Cliente`, `TipoDocumento::DocumentoIdentidad`, `prv_documentos.capturada_en` y `sol_clientes.verificada_por_oficina_*`; la migración amplía los CHECK de `prv_documentos` y de los tipos de aviso.
- El panel muestra la verificación en la ficha del cliente y en la cola de documentos; la ficha ofrece «Aprobar sin su documento» con motivo.
- Cambia el contrato de la API: tres operaciones nuevas, esquema `VerificacionDeIdentidad`.
- Revisable: el plazo de 10 minutos de la selfie y que el documento sea una sola foto (el carnet suele tener dos caras).
