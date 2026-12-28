# Política de precio y pago

**Agrocom SRL · Vigente** · Decisión: ADR 0034, ADR 0045, ADR 0052 · Especificación: `docs/especificacion/marketplace.md` §8.2

## Precio por hectárea

- Lo propone el cliente al publicar y se negocia con cada operador (política de negociación).
- Al adjudicar queda congelado como `precio_ha_acordado`; no cambia después, salvo por la resolución de un reclamo.
- No hay precio de referencia: lo ponen el cliente y el proveedor. El sistema solo rechaza un precio por encima de un máximo de sanidad (parámetro) para evitar errores de digitación.

## Monto

- **Estimado** al adjudicar: hectáreas solicitadas por precio acordado.
- **Final** al finalizar el operador (ADR 0102): hectáreas solicitadas por precio acordado, redondeado a 2 decimales (la plataforma ya no recibe las hectáreas que el operador dice haber ejecutado, así que las ejecutadas quedan iguales a las solicitadas, ADR 0052). Todo se calcula en decimal exacto.
- Si un reclamo resuelto fija un monto ajustado, ese pasa a ser el final vigente.

## Pago

- La aplicación no procesa cobros. El cliente paga al proveedor fuera de ella (transferencia o efectivo) y la app muestra el monto a pagar.
- La plataforma no registra el pago ni pide confirmar el precio final: el monto final que muestra el servidor es el monto a pagar y cualquier desacuerdo se resuelve por un reclamo.
- Los reembolsos que resulten de un reclamo se liquidan entre las partes fuera de la aplicación.

## Comisión

La plataforma no calcula ni cobra comisión. El modelo de ingresos de Agrocom se define fuera de la aplicación; cualquier cambio que lo traiga al sistema se decide en un ADR nuevo.

## Transparencia

Cliente y proveedor ven el mismo precio acordado, el mismo monto estimado y el mismo monto final. Soporte explica cualquier diferencia con el expediente.
