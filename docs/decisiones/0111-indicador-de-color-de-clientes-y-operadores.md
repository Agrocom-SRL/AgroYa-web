# ADR 0111 — Indicador de color de clientes y operadores

**Estado:** Aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Relacionada con:** ADR 0058 (penalizaciones), ADR 0096 (fichas del panel), ADR 0097 (cuentas de revisión) y ADR 0099.

## Decisión

1. Cada cliente y operador tiene en el panel un indicador **solo informativo**: no suspende, limita, avisa ni elimina. Decide el administrador. Nunca sale por la API de las apps ni lo ve otro usuario; las cuentas de revisión de las tiendas no lo tienen.
2. Posición entera de -100 (rojo) a 100 (blanco), con 0 en verde. Hacia la izquierda el **riesgo** (amarillo, naranja, rojo; el negro solo con un veto de un administrador, hoy sin pantalla: `ind_posiciones.vetado_en`). Hacia la derecha la **inactividad** (lechuga, pistacho, blanco). Con cualquier punto de riesgo no se muestra inactividad.
3. El riesgo sale de hechos confirmados de los últimos 180 días: rescisiones firmes (sus puntos), reclamos resueltos en contra (3; en parte 1, contra quien no lo abrió), reportes del chat confirmados (2) y el promedio de calificaciones bajo 3,5 con 5 o más de al menos 3 personas, donde cada persona pesa una vez. Un trabajo cuenta una vez (la señal mayor) y la misma contraparte una vez cada 90 días. Lo del proveedor de una empresa se le cuenta solo a la cuenta titular.
4. Pesos, cortes y tramos viven en `config/indicadores.php`.
5. La actividad es `sec_usuarios.ultima_actividad_en`, escrita como mucho una vez al día por cuenta al usar su sesión (abrir la app cuenta). Las cuentas anteriores se rellenan con la fecha más reciente entre sesiones, aparatos con push, solicitudes, ofertas y mensajes.
6. El módulo `Indicadores` reúne los hechos por contratos que implementa cada módulo dueño y guarda la posición en `ind_posiciones` para filtrar y ordenar; se refresca al cambiar un hecho y cada día (`indicadores:recalcular`).

7. La tarjeta solo detalla los hechos cuyo módulo el rol puede ver; el resto se cuenta sin tipo, fecha ni enlace. Las cuentas eliminadas o anonimizadas no tienen indicador ni fecha de actividad. El listado nunca calcula: lo que falta lo toma la tarea cada cinco minutos.

## Fuera de alcance

El veto, y cualquier efecto sobre prioridad, publicación, negociación o avisos.
