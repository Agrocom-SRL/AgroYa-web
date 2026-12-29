# ADR 0111 — Indicador de color de clientes y operadores

**Estado:** Aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Relacionada con:** ADR 0058 (penalizaciones), ADR 0096 (fichas del panel), ADR 0097 (cuentas de revisión) y ADR 0099.

## Decisión

1. Cada cliente y operador tiene en el panel un indicador **solo informativo**: no suspende, limita, avisa ni elimina. Decide el administrador. Nunca sale por la API de las apps ni lo ve otro usuario; las cuentas de revisión de las tiendas no lo tienen.
2. Posición entera de -100 (rojo) a 100 (blanco), con 0 en verde. Hacia la izquierda el **riesgo** (amarillo claro, naranja, naranja oscuro y rojo, siempre con el nombre del nivel al lado; el negro solo con un veto de un administrador, hoy sin pantalla: `ind_posiciones.vetado_en`). Hacia la derecha la **inactividad** (lechuga, pistacho, blanco). Con cualquier punto de riesgo no se muestra inactividad.
3. El riesgo sale de hechos confirmados de los últimos 180 días: rescisiones firmes (sus puntos), reclamos resueltos en contra (3; en parte 1, contra quien no lo abrió), reportes del chat confirmados (2) y el promedio de calificaciones bajo 3,5 con 5 o más de al menos 3 personas, donde cada persona pesa una vez. Un trabajo cuenta una vez (la señal mayor) y la misma contraparte una vez cada 90 días. Lo del proveedor de una empresa se le cuenta solo a la cuenta titular.
4. Pesos, cortes y tramos viven en `config/indicadores.php`.
5. La actividad es `sec_usuarios.ultima_actividad_en`, escrita como mucho una vez al día por cuenta al usar su sesión (abrir la app cuenta). Las cuentas anteriores se rellenan con la fecha más reciente entre sesiones, aparatos con push, solicitudes, ofertas y mensajes.
6. El módulo `Indicadores` reúne los hechos por contratos que implementa cada módulo dueño y guarda en `ind_posiciones` la posición, cuántos hechos hay de cada clase y la última actividad, para listar, filtrar y ordenar; se refresca al cambiar un hecho y cada día (`indicadores:recalcular`).

7. Solo se detallan los hechos cuyo módulo el rol puede ver, tanto en la página de la cuenta como en la línea «qué pasó» de la lista; el resto se cuenta sin tipo, fecha ni enlace. Las cuentas eliminadas o anonimizadas no tienen indicador ni fecha de actividad. La lista nunca calcula: lo que falta lo toma la tarea cada cinco minutos.

## Lugar en el panel

8. El indicador vive en **Mercado › Calificaciones**, una sola entrada de menú con tres pestañas, cada una con su permiso y su contador de pendientes: «Usuarios por revisar» (`solicitudes.cliente.ver` o `proveedores.operador.ver`, cada uno para su tipo de cuenta), «Calificaciones» (moderación, `calificaciones.calificacion.ver`) y «Penalizaciones» (`calificaciones.sancion.ver`). A la sección se entra solo con el permiso de calificaciones o el de penalizaciones; los de cliente y operador deciden qué cuentas se ven en ella. `/panel/sanciones` redirige a su pestaña.
9. «Usuarios por revisar» muestra el resumen por tramos, que filtra la lista, y las cuentas de mayor a menor riesgo: por defecto las que requieren atención o más, y todas si se pide. Cada cuenta tiene su página en Mercado, con la barra, los hechos, sus calificaciones y penalizaciones y el enlace a la ficha. La única acción manual es «Suspender», con el caso de uso y el permiso de la ficha.
10. Las fichas y listados de Cuentas y el tablero de Métricas no muestran el indicador.

## Fuera de alcance

El veto, eliminar la cuenta y escribirle desde su página, y cualquier efecto sobre prioridad, publicación, negociación o avisos.
