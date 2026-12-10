# ADR 0076 — Transparencia del orden de ofertas y derechos de datos por proceso manual

**Estado:** aceptada, revisable · **Fecha:** 2026-12-10 · **Decide:** el dueño · **Relacionada con:** ADR 0046, ADR 0072, ADR 0075 · Política: `docs/politicas/derechos_de_datos.md` y `legal.md`

## Contexto

La auditoría de los textos legales encontró tres cosas que el código y el texto decían distinto: los términos afirmaban que los operadores propios no tienen prioridad, pero la app ordena las ofertas con ellos primero; los textos hablaban de un cupo de «hasta tres operadores a la vez» que el código no implementa; y la privacidad prometía copia y portabilidad de los datos sin endpoint ni proceso.

## Decisión

1. **El texto cambia, no la app.** Los términos dicen que el orden «Recomendado» muestra primero las ofertas de los operadores de Agrocom y luego las demás por calificación, y que el cliente puede ordenar por menor precio, mejor calificación o más reciente.
2. **No hay cupo de conversaciones.** Se quita «hasta tres operadores a la vez» del sitio, los términos, la privacidad y los documentos que lo daban por hecho. El diseño de bandeja y cola queda marcado como no implementado.
3. **Acceso y portabilidad son manuales.** Se piden por ticket de soporte o por el correo de contacto, y la oficina responde en hasta 30 días, según `derechos_de_datos.md`. Un endpoint de exportación sería otra decisión.
4. **Re-aceptación sin decidir.** Los textos describen lo que hace el código: se publica la versión nueva y seguir usando el servicio implica aceptarla. No prometen una pantalla de re-aceptación.

## Consecuencias

- Términos `2026-5` y privacidad `2026-7`.
- El alta de un operador desde el panel pide la casilla de mayoría de edad, como el alta de proveedores (ADR 0075).
