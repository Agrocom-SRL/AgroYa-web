# ADR 0062 — Aprobación del operador por la oficina sin todos sus documentos

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Amplía:** ADR 0046 (puntos 16 y 19) y ADR 0060 (punto 5) al operador de un proveedor · **Conserva:** ADR 0032 (ciclo de aprobación) y la separación de funciones.

## Contexto

El ADR 0046 permite aprobar una cuenta «verificada por la oficina» cuando el administrador comprobó la identidad en persona, y el ADR 0060 lo implementó para el cliente (`CambiarEstadoDeCliente::aprobar`, motivo obligatorio, marca en `sol_clientes`). El operador que llega a la oficina sin su selfie o su cédula aprobadas no tenía ese camino: `ResolverAprobacion` lanzaba `DocumentosIncompletos` y el administrador debía esperar a que los subiera.

## Decisión

1. **Misma vía que el cliente.** `ResolverAprobacion::ejecutar` recibe `motivoDeLaOficina`. Si al aprobar a un operador faltan documentos y hay motivo, aprueba y marca; sin motivo sigue lanzando `DocumentosIncompletos`. Solo aplica a la acción `aprobar` de un operador: el proveedor y el resto de acciones no cambian. Si no faltan documentos, el motivo se ignora y no hay marca.
2. **Marca en `prv_operadores`:** `verificada_por_oficina_en`, `_por` y `_motivo` (255), espejo de `sol_clientes`. El motivo se recorta y no se guarda vacío.
3. **Todo lo demás se conserva.** La transición pasa por la misma máquina de estados, deja su fila en `prv_cambios_estado`, anuncia `EstadoDeAprobacionCambiado` y respeta `SeparacionDeFunciones`: quien dio de alta al operador sigue sin poder aprobarlo, también por esta vía. El permiso es el mismo (`proveedores.operador.aprobar`).
4. **Panel.** `POST /panel/operadores/{id}/resolver` acepta `motivo_oficina` (opcional, máximo 255). La ficha muestra «Aprobar por la oficina» solo si faltan documentos y la ficha admite aprobar; abre el modal de aprobación con el motivo obligatorio. Tras aprobar, la ficha muestra la marca «Verificado por la oficina» con quién, cuándo y por qué.
5. **API pública sin cambios por ahora.** `GET /api/mis-datos` ya declara `verificacion.verificada_por_oficina`, que para el proveedor y el operador responde `null`. Exponerlo para el operador exige que la app le pida completar sus documentos (como al cliente, ADR 0046 punto 19) y es un cambio de contrato aparte, con su PR en la app.

## Alternativas descartadas

- **Marcar al aprobar aunque no falten documentos:** la marca diría algo falso. Solo se marca cuando de verdad faltaban.
- **Un permiso nuevo para esta vía:** aprobar sin documentos es una decisión del mismo rol que aprueba; el motivo y la marca dejan la huella para auditar.

## Consecuencias

- Nueva migración `agrega_verificacion_por_oficina_a_prv_operadores` (tres columnas nulas, `down()` las retira).
- Cambia `ResolverAprobacion` (parámetro opcional), `ResolverAprobacionRequest`, `AprobacionController`, la ficha del operador y `lang/es/proveedores.php`.
- Pendiente (otro PR): informar la marca en la API del operador y que la app `operador` pida completar los documentos.
