# ADR 0113 — Ninguna sanción se aplica sola

**Estado:** aceptada · **Fecha:** 2026-12-29 · **Decide:** el dueño · **Enmienda:** ADR 0058 (punto 7, prioridad baja) y ADR 0039 (punto 4, limitación de la publicación del cliente).

## Contexto

El sistema aplicaba sin intervención de nadie dos consecuencias por conducta: limitaba la publicación del cliente con promedio bajo 3,5 (10 calificaciones o más, tras 30 días de aviso) y bajaba la prioridad del proveedor con 3 puntos o más de rescisión (fuera de la primera oleada y al final de su grupo en el comparador).

## Decisión

Ninguna sanción se aplica sola: la decide un administrador a mano.

1. El cliente con promedio bajo recibe el aviso y publica como cualquiera. Se retiran la evaluación diaria `solicitudes:evaluar-clientes`, el evento y la regla de «publicación limitada» y su plazo de configuración.
2. Los puntos por rescisión no cambian las oleadas de avisos ni el orden del comparador. El orden sigue siendo: propios primero y luego calificación (incluidas las estrellas por rescisión, que ya cuentan en el promedio).
3. El nivel `prioridad_baja` deja de emitirse: de 3 a 5 puntos el nivel es `aviso`.

Se conservan: el registro de rescisiones con sus puntos y la calificación de 1 estrella; la insignia de cumplimiento bajo (es información, no cambia nada por sí sola); la restricción que el sistema propone y un administrador confirma o descarta; las ya confirmadas; y la suspensión por documento vencido.

## Contrato y datos

- El contrato no cambia de forma: `publicacion_limitada` viaja siempre `false` y `prioridad_baja` sigue en los enumerados de nivel, porque las apps los leen.
- El tipo de aviso `publicacion_limitada` se conserva para mostrar los ya enviados.
- La migración `2027_02_23_100000` vacía `sol_clientes.publicacion_limitada_en`. La columna se conserva. La prioridad baja no guardaba datos: se calculaba al leer.

## Pendiente de decidir

Consecuencias automáticas que siguen vigentes: la insignia de cumplimiento bajo; que quien canceló o rescindió no vuelva a negociar esa solicitud; que quien rescindió quede fuera de la primera oleada de avisos de su republicación (ADR 0064; en las siguientes oleadas sí recibe el aviso); y las estrellas de una rescisión, que mueven el orden por calificación.
