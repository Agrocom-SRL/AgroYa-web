# ADR 0062 — Aprobación del operador por la oficina sin todos sus documentos

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Amplía:** ADR 0046 (puntos 16 y 19) y ADR 0060 (punto 5) al operador de un proveedor · **Conserva:** ADR 0032 (ciclo de aprobación) y la separación de funciones.

## Contexto

El ADR 0046 permite aprobar una cuenta «verificada por la oficina» cuando el administrador comprobó la identidad en persona, y el ADR 0060 lo implementó para el cliente (`CambiarEstadoDeCliente::aprobar`, motivo obligatorio, marca en `sol_clientes`). El operador que llega a la oficina sin su selfie o su cédula aprobadas no tenía ese camino: `ResolverAprobacion` lanzaba `DocumentosIncompletos` y el administrador debía esperar a que los subiera.

## Decisión

1. **Misma vía que el cliente.** `ResolverAprobacion::ejecutar` recibe `motivoDeLaOficina`. Si al aprobar a un operador faltan documentos y hay motivo, aprueba y marca; sin motivo sigue lanzando `DocumentosIncompletos`. Solo aplica a la acción `aprobar` de un operador: el proveedor y el resto de acciones no cambian. Si no faltan documentos, el motivo se ignora y no hay marca.
2. **Marca en `prv_operadores`:** `verificada_por_oficina_en`, `_por` y `_motivo` (255), espejo de `sol_clientes`. El motivo se recorta y no se guarda vacío.
3. **Todo lo demás se conserva.** La transición pasa por la misma máquina de estados, deja su fila en `prv_cambios_estado`, anuncia `EstadoDeAprobacionCambiado` y respeta `SeparacionDeFunciones`: nadie aprueba su propia cuenta, también por esta vía. El permiso es el mismo (`proveedores.operador.aprobar`). *(Enmienda 2026-12-21, pedido del dueño: «una opción manual para aprobar operadores sin documentos, como tienen los clientes».)* La separación compara al actor con la cuenta dueña del sujeto (`prv_operadores.usuario_id`, `prv_proveedores.usuario_titular_id`), no con `created_by`, como ya decían el ADR 0046 (punto 20) y el 0044 (punto 3): el administrador que dio de alta al operador en la oficina lo aprueba él mismo, con o sin sus documentos, igual que al cliente. El dron conserva la regla anterior (quien lo cargó no lo aprueba).
4. **Panel.** `POST /panel/operadores/{id}/resolver` acepta `motivo_oficina` (opcional, máximo 255). La ficha muestra «Aprobar sin sus documentos» (antes «Aprobar por la oficina») solo si faltan documentos y la ficha admite aprobar; abre el modal de aprobación con el motivo obligatorio. Tras aprobar, la ficha muestra la marca «Verificado por la oficina» con quién, cuándo y por qué.
5. **API pública sin cambios por ahora.** `GET /api/mis-datos` ya declara `verificacion.verificada_por_oficina`, que para el proveedor y el operador responde `null`. Exponerlo para el operador exige que la app le pida completar sus documentos (como al cliente, ADR 0046 punto 19) y es un cambio de contrato aparte, con su PR en la app.

## Enmienda (2026-12-21): la verificación por la oficina habilita al operador para operar, igual que al cliente

Aprobar a un operador sin documentos no lo dejaba ofertar: `Flota` (`LecturaEquiposEloquent::aptosDe()`) seguía exigiendo `documentos_faltantes === []` para la aptitud de su equipo, sin mirar la marca de la oficina — el cliente verificado por la oficina sí podía operar (ADR 0046), pero el operador no. Decisión del dueño: la verificación por la oficina habilita al operador para operar, igual que al cliente. `DatosOperador` (el contrato de `Proveedores` que usan `Flota` y `Negociacion`) suma `verificadaPorOficina`; la aptitud del equipo cuenta al operador como documentado si no le faltan documentos **o** si está verificado por la oficina. No cambia nada más: la app le sigue pidiendo completar sus documentos (punto 5 sigue pendiente, aparte), y la marca solo existe cuando de verdad faltaban documentos al aprobar.

## Nota sobre la persistencia de la marca (2026-12-21/22)

La marca «verificado por la oficina» (`verificada_por_oficina_en`/`_por`/`_motivo`) es **persistente**: una vez puesta, no caduca ni se revisa de nuevo aunque los documentos del operador cambien después (se suban, venzan o se rechacen). `LecturaEquiposEloquent::aptosDe()` cuenta al operador como documentado mientras la marca exista, sin mirar el estado real de sus documentos en ese momento. Queda como decisión del dueño revisar si corresponde darle un vencimiento, revalidarla al cambiar los documentos, o dejarla como está.

## Alternativas descartadas

- **Marcar al aprobar aunque no falten documentos:** la marca diría algo falso. Solo se marca cuando de verdad faltaban.
- **Un permiso nuevo para esta vía:** aprobar sin documentos es una decisión del mismo rol que aprueba; el motivo y la marca dejan la huella para auditar.

## Consecuencias

- Nueva migración `agrega_verificacion_por_oficina_a_prv_operadores` (tres columnas nulas, `down()` las retira).
- Cambia `ResolverAprobacion` (parámetro opcional), `ResolverAprobacionRequest`, `AprobacionController`, la ficha del operador y `lang/es/proveedores.php`.
- Pendiente (otro PR): informar la marca en la API del operador y que la app `operador` pida completar los documentos.

## Nota (2026-12-28, ADR 0103)

El motivo pasa a ser opcional y nunca impide aprobar; sin documentos también se aprueba y se marca. El dron ya no conserva la regla «quien lo cargó no lo aprueba». El historial guarda qué faltaba y si lo aprobó quien lo registró. Detalle en el [ADR 0103](0103-el-administrador-aprueba-todo-sin-restricciones.md).
