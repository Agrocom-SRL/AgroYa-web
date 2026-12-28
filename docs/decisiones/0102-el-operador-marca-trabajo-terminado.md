# ADR 0102 — El operador marca «Trabajo terminado»

**Estado:** aceptada · **Fecha:** 2026-12-28 · **Decide:** el dueño · **Modifica:** [ADR 0052](0052-alcance-reducido-rescision-con-penalizacion-y-cierre-por-el-cliente.md), punto 4 (cierre por el cliente) · **Completada por:** [ADR 0104](0104-fotos-de-avance-y-cierre-por-el-administrador.md) en el punto 8 (cierre por el administrador) · **Referencia:** ADR 0061 de la app (`AgroYa`), que mueve el botón de la app del cliente a la del operador; ADR 0058 (partes del trabajo y «Trabajo iniciado»).

## Contexto

El ADR 0052 dejó el cierre en manos del cliente. Quien sabe cuándo terminó el trabajo es quien lo hizo: el operador. El dueño decidió el 28/12/2026 que «Trabajo terminado» lo marca el operador.

Las apps 1.0.2 ya instaladas tienen el botón en la del cliente y no en la del operador. Si el servidor dejara de aceptarlo de un día para otro, los trabajos de esas cuentas quedarían sin cierre, sin calificación y sin reclamo.

## Decisión

1. **Finaliza el proveedor adjudicado.** `POST /api/solicitudes/{id}/finalizar` (sin cuerpo) lo pide el titular o un operador del proveedor adjudicado, con la misma regla de partes que rescindir (`PartesDelServicio`). Quien no es parte recibe 404.
2. **Lo demás no cambia.** Se finaliza desde `adjudicada` o `en_ejecucion`, sin exigir «Trabajo iniciado»; `monto_final` = hectáreas solicitadas × precio acordado en decimal exacto; `hectareas_ejecutadas` igual a las solicitadas, `porcentaje_avance` en 100 y `finalizada_en` abre el plazo de calificación y el de reclamo. Una segunda llamada responde 409 `estado_no_permite_finalizar`.
3. **El historial registra a quien finalizó** (`origen` `proveedor` o `cliente`, con su cuenta).
4. **Se avisa a la contraparte de quien finalizó**, con un texto que dice quién lo hizo, y el chat deja la línea «El operador finalizó el servicio». El evento en vivo `solicitud_finalizada` sigue llegando a las dos partes. El evento de dominio pasa a llamarse `SolicitudFinalizada` y lleva `finalizadaPor`.
5. **Compatibilidad transitoria.** El cliente de la solicitud todavía puede finalizar, solo por las apps 1.0.2. Está marcado como obsoleto en el contrato y ninguna app nueva lo usa.
6. **Sin permisos nuevos.** La cuenta de proveedor ya tiene `negociacion.oferta.proveedor`, el mismo permiso con que rescinde: no hay nada que sembrar en las instalaciones existentes.
7. **El chat se cierra al finalizar.** Con la solicitud `finalizada` o `calificada` ya no se envían mensajes ni fotos: el envío responde 409 `chat_cerrado` y `solo_lectura` es verdadero. Las dos partes siguen leyendo el historial. Antes seguía abierto los 7 días del plazo de calificación (ADR 0040, punto 4). Con un reclamo abierto (`en_reclamo`) se puede escribir, y rescindida (`cancelada`) queda de solo lectura, como hasta ahora. No cambian la retención de los mensajes, los reclamos ni el plazo de calificación.
8. **Si el operador no cierra, cierra el administrador.** El cliente lo pide con «Reportar problema» y un administrador finaliza el trabajo desde el panel. Lo implementa el [ADR 0104](0104-fotos-de-avance-y-cierre-por-el-administrador.md); aquí el caso de uso (`FinalizarTrabajo`) separa el cierre de quién lo pide, para sumar ese actor.

## Criterio de retiro de la compatibilidad

Se retira la aceptación del cliente cuando se cumplan las dos condiciones:

- las apps con el botón en la del operador están publicadas en las dos tiendas, para cliente y para operador; y
- pasaron 60 días seguidos sin ningún cierre con `origen` `cliente` en `sol_solicitud_cambios_estado` (`estado_nuevo` = `finalizada`).

Al retirarla, el cliente de la solicitud recibe 403 y se borran la rama `cliente` de `AvisarFinalizacion`, los textos `servicio_finalizado_por_cliente` y `finalizada_por.cliente` y esta nota del contrato. Los avisos y las líneas de chat ya escritos se conservan; el texto `finalizada_por.cliente` se borra solo si ya no quedan avisos que lo usen.

## Consecuencias

- El cliente ya no controla el momento del cierre. Si el operador finaliza un trabajo que no terminó, el cliente abre un reclamo (72 horas) y lo califica.
- Un trabajo que el operador no cierra queda `adjudicada` o `en_ejecucion`: el cliente con una app nueva no puede calificar ni reclamar hasta que un administrador lo finalice (punto 8). No hay cierre automático.
- Al pedir eliminar su cuenta, un cliente con un trabajo en curso recibe todavía la acción `finalizar_o_rescindir_servicio`: el código no cambia para no romper las apps instaladas.
- Los términos dicen desde el 28/12/2026 que lo marca el operador y que el chat queda solo para leer (decisión del dueño). La migración `2027_02_14_100000_corrige_quien_marca_trabajo_terminado_en_terminos` publica la versión nueva donde ya hay una publicada, cambiando solo esas frases; no obliga a aceptarlos otra vez (enmienda del 22/12/2026 al ADR 0077).
- `GET /api/proveedores/mi/servicios` suma `limpieza` y `disposicion_lotes`, para que el operador vea en su trabajo lo mismo que vio al ofertar.

## Alternativas descartadas

- **Cortar al cliente de inmediato.** Deja sin cierre los trabajos de las apps 1.0.2.
- **Que el cliente confirme el cierre del operador.** Agrega un paso y un estado; el reclamo ya cubre el desacuerdo.
