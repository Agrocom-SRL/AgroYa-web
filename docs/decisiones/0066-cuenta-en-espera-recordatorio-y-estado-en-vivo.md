# ADR 0066 — Cuenta «en espera», recordatorio de documentos y estado de cuenta en vivo

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Amplía:** ADR 0046 (puntos 16 y 19: aprobar sin documentos y cuenta que opera solo si está aprobada) y ADR 0062 «Aprobación del operador por la oficina» (marca «verificada por la oficina») · **Se apoya en:** ADR 0061 (sincronización en vivo), ADR 0059 (push), ADR 0025 (avisos)

## Contexto

La oficina puede aprobar a un cliente o a un operador sin todos sus documentos (ADR 0046 y 0062). Faltaba que el sistema siguiera pidiéndoselos, que un administrador pudiera pausar a una cuenta sin suspenderla, y que la app que tiene abierta la cuenta se enterara de esos cambios sin cerrar sesión.

## Decisión

1. **Entrar no exige documentos completos.** Cualquier cuenta, de cliente o de operador, entra a la app aunque no haya terminado su documentación. Lo que la app muestra de «qué falta» lo dice el servidor (`GET /api/cuenta/mis-datos`).
2. **Cuenta «en espera»: marca manual del administrador, no un bloqueo.** `en_espera_desde`, `en_espera_por` y `en_espera_motivo` en `sol_clientes`, `prv_operadores` y `prv_proveedores`. La tabla del titular se incluye porque el titular también opera en el mercado (oferta y recibe avisos): sin la marca ahí quedaría una cuenta de la app imposible de poner en espera. El estado de aprobación no cambia.
3. **Qué frena y qué no.** Un **cliente** en espera no publica ni republica solicitudes nuevas (`403 cuenta_en_espera`). Un **proveedor u operador** en espera no recibe el aviso de solicitudes nuevas (`usuariosParaAvisoDeNuevasSolicitudes` lo excluye), no ve el mercado (`GET /api/mercado` y su detalle responden `403 cuenta_en_espera`, coherente con `proveedor_no_habilitado`, que también es un 403 y no una lista vacía) y no ofrece sobre solicitudes nuevas (`POST /api/solicitudes/{id}/ofertas`, `403`). **Nada más se bloquea:** trabajos en curso, chat, finalizar, calificar, reclamos, editar las solicitudes que ya tiene, y contraofertar o aceptar en las negociaciones que ya existen. Es la regla de dominio del servidor; la app solo la muestra.
4. **Quién y cómo.** Un administrador con el permiso de suspender al sujeto la pone y la quita desde su ficha del panel (cliente, operador y proveedor), **con motivo obligatorio en los dos sentidos**. Queda en la bitácora de la plataforma (antes y después, con su autor, porque las fichas son modelos con bitácora), en la ficha con quién, cuándo y por qué, y se avisa a la cuenta al ponerla y al quitarla (campana y push, tipos `cuenta_en_espera` y `cuenta_fuera_de_espera`). No hay permiso nuevo. El listado de clientes se filtra por «En espera».
5. **Recordatorio de documentos.** A una cuenta aprobada por la oficina con documentos por subir (cliente y operador con la marca «verificada por la oficina»; el titular no tiene la marca) se le avisa (campana y push, tipo `documentos_pendientes`) al aprobarla y luego cada `cuentas.recordatorio_documentos.cada_dias` (3) días, hasta `maximo` (5) avisos. Los comandos `solicitudes:recordar-documentos` y `proveedores:recordar-documentos` corren a diario; son idempotentes (la clave del aviso lleva el número y la ficha guarda cuántos van y cuándo fue el último) y se detienen solos cuando a la cuenta ya no le queda nada por subir: lo que espera revisión cuenta como subido. Estar en espera no frena el recordatorio.
6. **Estado de cuenta en vivo.** Al aprobar (y rechazar, suspender o rehabilitar), al poner o quitar de espera y al subir o revisar un documento, el servidor emite el broadcast privado `cuenta.actualizada` (`CuentaActualizada`, `ShouldDispatchAfterCommit`, cola `envivo`) al canal `usuario.{id}` de la cuenta, con un payload mínimo: `motivo`, `estado`, `en_espera`, `documentos_completos`, `ocurrido_en`. Sin el motivo de la espera: la app relee `GET /api/cuenta/mis-datos`.
7. **«Mis datos» con el estado a la vista.** `GET /api/cuenta/mis-datos` agrega `estado`, `documentos_faltantes`, `verificada_por_oficina` (ahora también para el operador, que antes devolvía `null`), `en_espera` (`{desde, motivo}` o `null`) y `permisos` (`puede_publicar`, `recibe_solicitudes`), calculados en el servidor con la aprobación, la espera, la publicación limitada y las restricciones. Los campos anteriores no cambian.
8. **Terminal al subir.** La respuesta de subir la selfie o el documento (`PUT /api/verificacion/selfie` y `/documento`) y la del operador (`POST /api/proveedores/documentos`) devuelven `siguiente_paso: inicio` cuando la cuenta, pendiente o aprobada, ya no tiene nada más por subir: la app sigue al inicio sin esperar la revisión. `GET /api/verificacion` conserva `en_revision` y `listo`.

## Alternativas descartadas

- **Un solo estado nuevo en la máquina de aprobación:** mezcla una pausa manual con el ciclo de aprobación y obligaría a que `suspendido` y «en espera» compitieran; la espera es ortogonal y reversible.
- **Lista vacía en el mercado para quien está en espera:** esconde la causa. Un 403 con código y motivo deja a la app explicarla.
- **Un permiso nuevo para poner en espera:** es una decisión del mismo rol que suspende; el motivo y la bitácora dejan la huella.

## Consecuencias

- Migraciones `2027_01_05_100200` a `100202` (columnas por tabla) y `100210` (amplía el CHECK de tipos de `ntf_notificaciones`; el `create` también los lista).
- `AvisoDeSujeto` y `EstadoDeCuentaCambio` (eventos de `Compartido`), `ReglaAvisoDeSujeto`, `CuentaActualizada`.
- El push de los tres tipos nuevos (`cuenta_en_espera`, `cuenta_fuera_de_espera`, `documentos_pendientes`) sale por el canal `cuenta` (`CanalPush::deTipo`, categoría `cuenta`, perfil sonoro `cuenta`); sus textos están en `lang/es/push.php`.
- La app adopta el contrato (código `cuenta_en_espera`, campos de «mis datos», evento y `inicio`) en su propio PR.
