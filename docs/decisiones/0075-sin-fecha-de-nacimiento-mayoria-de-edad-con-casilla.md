# ADR 0075: Sin fecha de nacimiento: la mayoría de edad se declara con una casilla

- Estado: aceptada
- Relacionada con: ADR 0046, ADR 0047; en la app (`AgroYa`), ADR 0040

## Contexto
El registro del proveedor pedía la fecha de nacimiento (y la del operador, opcional) solo para comprobar que quien vuela es mayor de edad. La empresa no necesita ese dato: ya existe la casilla «Soy mayor de 18 años» (`mayor_de_edad`), que se guarda como `sec_usuarios.mayoria_declarada_en`. Recoger menos datos personales reduce el riesgo y lo que hay que anonimizar al eliminar una cuenta.

## Decisión
- Se elimina `fecha_nacimiento` de `sec_personas` y de `prv_proveedores` (migración nueva; `down()` recrea la columna vacía). Se borra y no pasa a `respaldo_*`: es un dato personal (excepción permanente del invariante 15, ADR 0047).
- La API ya no la recibe ni la devuelve (registro de cliente, proveedor y operador, y «mis datos»). Si una app vieja la envía se ignora sin error: no está en las reglas ni se guarda.
- `mayor_de_edad` es obligatorio (`accepted`) en el registro de cliente, proveedor y operador. El alta manual del panel pide la casilla «Declara ser mayor de 18 años» en lugar de la fecha.
- Persona única: dos registros son la misma persona por tipo y número de documento; ya no se compara la fecha.
- La política de privacidad sube a la versión `2026-6`: solo se guarda la declaración de mayoría de edad y su fecha.

## Consecuencias
Contrato: campo eliminado de request y respuesta, y `mayor_de_edad` requerido en `POST /api/proveedores/operadores`. La app hace lo mismo en su ADR 0040. Se actualizan las referencias en los ADR 0046 y 0047.
